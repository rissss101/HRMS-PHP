/**
 * Glosev HRMS — Shared Personal PDF Export Engine (jsPDF + AutoTable)
 * Generates branded personal transaction history reports for Leave, Claim, Activity, and Attendance modules.
 */
(function () {
    function formatPdfDate(dateObj) {
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var dd = String(dateObj.getDate()).padStart(2, '0');
        var mmm = months[dateObj.getMonth()];
        var yyyy = dateObj.getFullYear();
        return dd + '-' + mmm + '-' + yyyy;
    }

    window.exportPersonalPdf = function (moduleName) {
        if (!window.jspdf || !window.jspdf.jsPDF) {
            alert('PDF export library is still loading. Please try again in a moment.');
            return;
        }

        var cfg = window.PERSONAL_PDF_CONFIG || {};
        var modLabel = (moduleName || cfg.moduleName || 'Transaction').trim();
        var userName = (cfg.userName || 'Employee').trim();
        var staffId  = (cfg.staffId  || 'N/A').trim();
        var deptName = (cfg.department || '').trim();
        var logoB64  = cfg.logoBase64 || '';

        var tableEl = document.getElementById('personalHistoryTable');
        if (!tableEl && cfg.tableSelector) {
            tableEl = document.querySelector(cfg.tableSelector);
        }
        if (!tableEl) {
            alert('Could not locate personal history table to export.');
            return;
        }

        var jsPDF = window.jspdf.jsPDF;
        var doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });

        // Helper to extract clean cell text without Material Symbols ligature names and sanitize "apartment" -> "Office"
        function extractCleanCellText(cell) {
            if (!cell) return '';
            var clone = cell.cloneNode(true);
            var icons = clone.querySelectorAll('.material-symbols-outlined');
            Array.from(icons).forEach(function (ic) {
                ic.remove();
            });
            var text = (clone.innerText || clone.textContent || '').replace(/\s+/g, ' ').trim();
            text = text.replace(/apartment/gi, 'Office');
            text = text.replace(/\bOffice\s+Office\b/gi, 'Office');
            return text;
        }

        // Extract non-action columns from thead
        var isAttendance = modLabel.toUpperCase().indexOf('ATTENDANCE') !== -1;
        var thElements = Array.from(tableEl.querySelectorAll('thead tr th'));
        var excludedHeaders = ['ACTION', 'ACTIONS', 'DETAILS'];
        var includedIndices = [];
        var tableHeaders = [];
        var hasOvertimeCol = false;
        var totalHoursHeaderPos = -1;

        thElements.forEach(function (th, idx) {
            var label = (th.textContent || '').replace(/\s+/g, ' ').trim();
            var upper = label.toUpperCase();
            if (excludedHeaders.indexOf(upper) === -1) {
                includedIndices.push(idx);
                if (upper === 'OVERTIME (OT)' || upper === 'OVERTIME' || upper === 'TOTAL OVERTIME') {
                    tableHeaders.push('Total Overtime');
                    hasOvertimeCol = true;
                } else {
                    if (upper === 'TOTAL HOURS' || upper === 'HOURS') {
                        totalHoursHeaderPos = tableHeaders.length;
                    }
                    tableHeaders.push(label);
                }
            }
        });

        // Task 3: Ensure "Total Overtime" column is present in tableHeaders for Attendance reports
        var injectedOtColIndex = -1;
        if (isAttendance && !hasOvertimeCol) {
            injectedOtColIndex = totalHoursHeaderPos >= 0 ? (totalHoursHeaderPos + 1) : tableHeaders.length;
            tableHeaders.splice(injectedOtColIndex, 0, 'Total Overtime');
        }

        // Purchase claims (rows carrying data-pdf-items): Remarks cell = remark on the first line,
        // then one numbered line per item. Returns null for every other row.
        function buildPurchaseRemarks(tr) {
            var itemsAttr = tr.getAttribute('data-pdf-items');
            if (!itemsAttr) return null;
            var items = [];
            try {
                items = JSON.parse(itemsAttr) || [];
            } catch (e) {
                items = [];
            }
            var remark = (tr.getAttribute('data-pdf-remarks') || '').trim();
            var lines = [remark || '-'];
            items.forEach(function (it, idx) {
                lines.push((idx + 1) + '. ' + (it.category || '-') + ' - ' + (it.description || '-') +
                           ' (RM ' + (parseFloat(it.amount) || 0).toFixed(2) + ')');
            });
            return lines.join('\n');
        }

        // Extract visible rows from tbody
        var visibleRows = [];
        var hasPurchaseItemRows = false;
        var bodyRows = Array.from(tableEl.querySelectorAll('tbody tr'));
        bodyRows.forEach(function (tr) {
            if (tr.style.display === 'none') return;
            var tds = Array.from(tr.querySelectorAll('td'));
            // Skip empty-state colspan row
            if (tds.length <= 1) return;
            var purchaseRemarks = buildPurchaseRemarks(tr);
            var rowData = includedIndices.map(function (colIdx, headerPos) {
                var cell = tds[colIdx];
                if (!cell) return '';
                if (tableHeaders[headerPos] === 'Total Overtime' && cell.getAttribute('data-ot')) {
                    return cell.getAttribute('data-ot').trim();
                }
                if (purchaseRemarks !== null && tableHeaders[headerPos] &&
                        tableHeaders[headerPos].toUpperCase() === 'REMARKS') {
                    hasPurchaseItemRows = true;
                    // Object cell: keeps item text (e.g. "chocolate") out of the "late" highlight check below
                    return { content: purchaseRemarks };
                }
                var cellText = extractCleanCellText(cell);
                if (tableHeaders[headerPos] && tableHeaders[headerPos].toUpperCase().indexOf('LOCATION') !== -1) {
                    if (/apartment/i.test(cellText)) {
                        cellText = 'Office';
                    } else {
                        cellText = cellText.replace(/apartment/gi, 'Office');
                    }
                }
                return cellText;
            });

            if (injectedOtColIndex >= 0) {
                var otVal = tr.getAttribute('data-ot') || '0 hrs';
                rowData.splice(injectedOtColIndex, 0, otVal);
            }

            visibleRows.push(rowData);
        });

        var now = new Date();
        var generatedDateStr = formatPdfDate(now);
        var pageWidth  = doc.internal.pageSize.getWidth();
        var pageHeight = doc.internal.pageSize.getHeight();
        var marginX    = 14;

        // 1. Top-Left Glosev Logo
        if (logoB64 && logoB64.indexOf('data:image/') === 0) {
            try {
                doc.addImage(logoB64, 'PNG', 14, 10, 40, 15);
            } catch (e) {
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(14);
                doc.setTextColor(31, 41, 55);
                doc.text('GLOSEV HRMS', marginX, 19);
            }
        } else {
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(14);
            doc.setTextColor(31, 41, 55);
            doc.text('GLOSEV HRMS', marginX, 19);
        }

        // 2. Formal Header: "PERSONAL HISTORY REPORT: [Module Name]"
        var reportTitle = 'PERSONAL HISTORY REPORT: ' + modLabel.toUpperCase();
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(13);
        doc.setTextColor(31, 41, 55);
        doc.text(reportTitle, pageWidth - marginX, 18, { align: 'right' });

        // Subtitle with Employee Name and Staff ID
        var subtitleText = 'Employee: ' + userName + ' | Staff ID: ' + staffId + (deptName ? (' | Dept: ' + deptName) : '');
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9.5);
        doc.setTextColor(107, 114, 128);
        doc.text(subtitleText, pageWidth - marginX, 23.5, { align: 'right' });

        // Divider line
        doc.setDrawColor(209, 213, 219);
        doc.setLineWidth(0.3);
        doc.line(marginX, 27.5, pageWidth - marginX, 27.5);

        // Metadata line
        var metadataLine = 'Employee: ' + userName +
                           ' (' + staffId + ')' +
                           ' | Module: ' + modLabel +
                           ' | Generated: ' + generatedDateStr +
                           ' | Total Records: ' + visibleRows.length;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(75, 85, 99);
        doc.text(metadataLine, marginX, 33);

        // 3. AutoTable with formal Glosev gray header (fillColor: [243, 244, 246])
        var tableBody = visibleRows.length > 0
            ? visibleRows
            : [[{ content: 'No personal ' + modLabel.toLowerCase() + ' records found.', colSpan: tableHeaders.length, styles: { halign: 'center', fontStyle: 'italic', textColor: [107, 114, 128] } }]];

        doc.autoTable({
            head: [tableHeaders],
            body: tableBody,
            startY: 37,
            margin: { left: marginX, right: marginX, bottom: 16 },
            // Multi-line Purchase rows move to the next page whole instead of splitting
            rowPageBreak: hasPurchaseItemRows ? 'avoid' : 'auto',
            theme: 'striped',
            headStyles: {
                fillColor: [243, 244, 246],
                textColor: [31, 41, 55],
                fontStyle: 'bold',
                fontSize: 9,
                cellPadding: 3,
                lineColor: [209, 213, 219],
                lineWidth: 0.2
            },
            bodyStyles: {
                fontSize: 8.5,
                textColor: [55, 65, 81],
                cellPadding: 2.8
            },
            alternateRowStyles: {
                fillColor: [249, 250, 251]
            },
            styles: {
                overflow: 'linebreak',
                lineColor: [229, 231, 235],
                lineWidth: 0.15
            },
            didParseCell: function (data) {
                if (data.cell.raw && data.cell.raw.toString().toLowerCase().indexOf('late') !== -1) {
                    data.cell.styles.fillColor = [254, 226, 226];
                    data.cell.styles.textColor = [185, 28, 28];
                    data.cell.styles.fontStyle = 'bold';
                }
            }
        });

        // 4. Footer page numbers
        var totalPages = doc.internal.getNumberOfPages();
        for (var i = 1; i <= totalPages; i++) {
            doc.setPage(i);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(107, 114, 128);
            doc.text('Page ' + i + ' of ' + totalPages, pageWidth / 2, pageHeight - 8, { align: 'center' });
        }

        var safeMod = modLabel.replace(/[^a-zA-Z0-9]+/g, '_');
        var safeStaff = staffId.replace(/[^a-zA-Z0-9_-]+/g, '');
        doc.save('Glosev_Personal_' + safeMod + '_' + safeStaff + '_' + generatedDateStr + '.pdf');
    };
})();

