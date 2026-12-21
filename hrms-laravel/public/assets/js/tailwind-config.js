/**
 * tailwind-config.js
 * Glosev HRMS Design System — Tailwind Configuration
 *
 * This file MUST be loaded AFTER the Tailwind CDN script tag so that
 * the `tailwind` object is available.
 *
 * Load order in <head>:
 *   1. <script src="https://cdn.tailwindcss.com?..."></script>
 *   2. <script src=".../tailwind-config.js"></script>
 */
tailwnd_config = tailwind.config = {
    safelist: [
        'bg-amber-50', 'text-amber-700', 'border-amber-200', 'bg-amber-500',
        'bg-emerald-50', 'text-emerald-700', 'border-emerald-200', 'bg-emerald-500',
        'bg-red-50', 'text-red-700', 'border-red-200', 'bg-red-500',
        'text-glosev-red', 'border-glosev-red', 'focus:ring-glosev-red',
        'appearance-none'
    ],
    theme: {
        extend: {
            colors: {
                "glosev-red":                 "#b7131a",
                "on-tertiary":                "#ffffff",
                "outline":                    "#906f6c",
                "on-primary":                 "#ffffff",
                "surface-container-low":      "#f3f3f3",
                "on-primary-fixed-variant":   "#93000d",
                "tertiary-container":         "#008097",
                "primary-container":          "#db322f",
                "primary-fixed":              "#ffdad6",
                "tertiary-fixed-dim":         "#72d4ef",
                "surface-bright":             "#f9f9f9",
                "on-background":              "#1a1c1c",
                "on-secondary":               "#ffffff",
                "on-tertiary-container":      "#f9fdff",
                "error":                      "#ba1a1a",
                "on-secondary-container":     "#636262",
                "on-surface-variant":         "#5b403d",
                "on-error-container":         "#93000a",
                "surface-variant":            "#e2e2e2",
                "on-error":                   "#ffffff",
                "surface-container":          "#eeeeee",
                "on-tertiary-fixed-variant":  "#004e5d",
                "secondary-fixed":            "#e5e2e1",
                "primary":                    "#b7131a",
                "on-primary-container":       "#fffbff",
                "secondary":                  "#5f5e5e",
                "surface-tint":               "#004e5d",
                "on-secondary-fixed-variant": "#474746",
                "surface-container-high":     "#e8e8e8",
                "surface-container-highest":  "#e2e2e2",
                "on-primary-fixed":           "#410002",
                "outline-variant":            "#e4beb9",
                "inverse-primary":            "#ffb4ac",
                "secondary-container":        "#e2dfde",
                "surface-container-lowest":   "#ffffff",
                "secondary-fixed-dim":        "#c8c6c5",
                "tertiary":                   "#006578",
                "error-container":            "#ffdad6",
                "on-tertiary-fixed":          "#001f27",
                "inverse-surface":            "#2f3131",
                "surface":                    "#f9f9f9",
                "on-surface":                 "#1a1c1c",
                "surface-dim":               "#dadada",
                "tertiary-fixed":             "#afecff",
                "inverse-on-surface":         "#f1f1f1",
                "background":                 "#f9f9f9",
                "on-secondary-fixed":         "#1c1b1b",
                "primary-fixed-dim":          "#ffb4ac"
            },
            borderRadius: {
                "DEFAULT": "0.125rem",
                "lg":      "0.25rem",
                "xl":      "0.5rem",
                "full":    "0.75rem"
            },
            spacing: {
                "md":               "16px",
                "base":             "8px",
                "lg":               "24px",
                "xs":               "4px",
                "sidebar-width":    "260px",
                "xl":               "32px",
                "sm":               "12px",
                "container-margin": "40px"
            },
            fontFamily: {
                "body-lg":              ["Inter"],
                "label-sm":             ["Inter"],
                "headline-lg":          ["Inter"],
                "display-lg":           ["Inter"],
                "headline-md":          ["Inter"],
                "body-md":              ["Inter"],
                "headline-lg-mobile":   ["Inter"]
            },
            fontSize: {
                "body-lg":            ["16px", { lineHeight: "24px",  fontWeight: "400" }],
                "label-sm":           ["12px",  { lineHeight: "16px",  letterSpacing: "0.05em", fontWeight: "600" }],
                "headline-lg":        ["28px",  { lineHeight: "36px",  letterSpacing: "-0.01em", fontWeight: "600" }],
                "display-lg":         ["36px",  { lineHeight: "44px",  letterSpacing: "-0.02em", fontWeight: "700" }],
                "headline-md":        ["20px",  { lineHeight: "28px",  fontWeight: "600" }],
                "body-md":            ["14px",  { lineHeight: "20px",  fontWeight: "400" }],
                "headline-lg-mobile": ["24px",  { lineHeight: "32px",  fontWeight: "600" }]
            }
        }
    }
};
