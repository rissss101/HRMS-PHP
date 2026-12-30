{{-- New on request (2026-12-28), no Java original: Team Ranking, a bar per staff member and the details of the one clicked.
     Data: TeamController::ranking. Script: public/assets/js/team-ranking.js. --}}
<style>
    /* The five leave colours stay apart from each other for colour-blind readers too, in any combination. */
    #teamRanking { --rank-main: #b7131a; --rank-AL: #1745c2; --rank-EL: #ed7429; --rank-UL: #9d113b; --rank-MC: #47beaa; --rank-HL: #c46ff3; }
    .rank-row { display: grid; grid-template-columns: minmax(0, 15rem) minmax(0, 1fr); align-items: center; column-gap: 1rem; width: 100%; padding: .5rem .75rem; border-radius: .5rem; text-align: left; cursor: pointer; }
    .rank-row:hover { background: #f9fafb; }
    .rank-row[aria-expanded="true"] { background: #fef2f2; box-shadow: inset 3px 0 0 var(--rank-main); }
    .rank-row:focus-visible { outline: 2px solid var(--rank-main); outline-offset: -2px; }
    .rank-plot { display: flex; align-items: center; gap: .5rem; min-height: 2rem; border-left: 1px solid #d1d5db; }
    .rank-plot > :only-child { margin-left: .5rem; }
    .rank-bar { display: flex; gap: 2px; height: 22px; min-width: 3px; transition: width .25s ease; }
    .rank-part { display: flex; align-items: center; justify-content: center; flex: 1 1 0; min-width: 3px; font-size: 11px; font-weight: 700; color: #fff; white-space: nowrap; }
    .rank-part:last-child { border-radius: 0 4px 4px 0; }
    .rank-part:hover { filter: brightness(1.12); }
    .rank-part[data-code="EL"], .rank-part[data-code="MC"], .rank-part[data-code="HL"] { color: #0b0b0b; }
    @media (max-width: 640px) { .rank-row { grid-template-columns: minmax(0, 1fr); row-gap: .25rem; } }
</style>
<section id="teamRanking" class="widget-card mb-xl" aria-labelledby="rankingTitle"
         data-url="{{ route('team.ranking') }}" data-today="{{ today()->format('Y-m') }}">
    <div class="widget-header flex-wrap gap-3">
        <div>
            <h2 id="rankingTitle" class="font-headline-md text-headline-md text-on-surface">Team Ranking</h2>
            <p class="font-body-md text-body-md text-secondary mt-[2px]">Highest first. Click a bar to see that person's details below the chart.</p>
        </div>
        <div class="flex flex-wrap items-end gap-3 w-full">
            @php($select = 'bg-gray-50 border border-gray-200 rounded-lg pl-3 pr-8 py-2 text-sm text-gray-800 font-medium focus:border-primary focus:ring-2 focus:ring-primary/10 cursor-pointer')
            <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Type
                <select id="rankingType" class="{{ $select }} normal-case tracking-normal">
                    @foreach ($rankingTypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Time
                <select id="rankingTime" class="{{ $select }} normal-case tracking-normal">
                    <option value="MONTHLY">Month</option>
                    <option value="QUARTERLY">Quarter</option>
                    <option value="YEARLY">Year</option>
                </select>
            </label>
            <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Period
                <select id="rankingPeriod" class="{{ $select }} normal-case tracking-normal"></select>
            </label>
            @if ($rankingDepartments !== [])
            <label class="flex flex-col gap-1 text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Department
                <select id="rankingDepartment" class="{{ $select }} normal-case tracking-normal">
                    <option value="">All departments</option>
                    @foreach ($rankingDepartments as $name)
                        <option value="{{ $name }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            <label id="rankingByField" class="hidden flex flex-col gap-1 text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Rank by
                <select id="rankingBy" class="{{ $select }} normal-case tracking-normal">
                    <option value="TIME">Total late time</option>
                    <option value="DAYS">Total late days</option>
                </select>
            </label>
        </div>
    </div>

    <div class="p-4">
        <ul id="rankingLegend" class="hidden flex flex-wrap gap-x-4 gap-y-1 mb-3 px-3 text-xs text-gray-600" aria-label="Leave types">
            @foreach ($rankingLeaveTypes as $code => $label)
                <li data-code="{{ $code }}" class="flex items-center gap-1.5">
                    <span class="w-3 h-3 rounded-sm" style="background: var(--rank-{{ $code }})"></span>{{ $label }} ({{ $code }})
                </li>
            @endforeach
        </ul>
        <p id="rankingState" class="py-8 text-center text-sm text-secondary" role="status">Loading&hellip;</p>
        <ol id="rankingBars" class="hidden flex flex-col gap-0.5 sm:max-h-[36rem] sm:overflow-y-auto transition-opacity" aria-labelledby="rankingTitle"></ol>
    </div>

    <div id="rankingDetail" class="hidden border-t border-outline-variant" aria-live="polite">
        <div class="flex items-start justify-between gap-3 px-lg py-md">
            <div>
                <h3 id="rankingDetailName" class="font-semibold text-on-surface text-base"></h3>
                <p id="rankingDetailInfo" class="text-sm text-secondary mt-[2px]"></p>
            </div>
            <button type="button" id="rankingDetailClose" class="p-1 rounded text-gray-500 hover:bg-gray-100" aria-label="Close details">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>
        <div class="overflow-x-auto max-h-[28rem] overflow-y-auto">
            <table class="w-full text-left border-collapse m-cards">
                <thead class="sticky top-0"><tr id="rankingDetailHead" class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary"></tr></thead>
                <tbody id="rankingDetailBody" class="divide-y divide-outline-variant text-sm text-on-surface"></tbody>
                <tfoot id="rankingDetailFoot" class="border-t-2 border-outline-variant text-sm font-semibold text-on-surface"></tfoot>
            </table>
        </div>
    </div>
    <div id="rankingTip" class="hidden fixed z-50 px-3 py-2 rounded-lg bg-gray-900 text-white text-xs shadow-lg pointer-events-none max-w-xs" role="presentation"></div>
</section>
