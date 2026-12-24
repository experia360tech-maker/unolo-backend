<style>
#workFilters{display:grid;grid-template-columns:minmax(0,1fr) auto auto;align-items:center;gap:12px;margin:0 0 18px}
#workFilters input{width:100%;min-width:0;margin:0;height:44px}
#workFilters button{width:auto;margin:0;height:44px;padding:0 20px}
#workClear{border:1px solid #cbd6d1;border-radius:12px;background:white}
@media(max-width:560px){
    #workFilters{grid-template-columns:1fr 1fr;gap:10px}
    #workSearch{grid-column:1/-1}
}
#workTable{overflow:auto;padding:0}
#workTable table{width:100%;border-collapse:collapse;font-size:14px;text-align:right;font-variant-numeric:tabular-nums}
#workTable th,#workTable td{padding:16px;border-bottom:1px solid #e7eee9}
#workTable th{background:#f5faf6;font-size:13px;white-space:nowrap}
#workTable :is(th,td):first-child{text-align:left;min-width:160px;overflow-wrap:anywhere}
#workTable button{padding:0;text-align:left;font-weight:650;color:#166754;overflow-wrap:anywhere}
#workTable small{display:block;margin-top:4px;color:#53695e}
#healthCards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
#healthCards .panel{margin:0;padding:22px;min-width:0}
#healthCards p{margin:4px 0 0;min-height:3.1em}
@media(max-width:1040px){
    #healthCards{grid-template-columns:minmax(0,1fr);gap:12px}
    #healthCards .panel{padding:16px}
    #healthCards p{min-height:0}
}
#healthCards p,#workforce p,#healthSummary{font-size:14px;color:#53695e;line-height:1.55}
#healthCards strong{display:block;font-size:clamp(22px,2.1vw,29px);line-height:1.3;margin:16px 0 0;overflow-wrap:anywhere}
#healthCards .split{border-top:1px solid #e7eee9;padding:14px 0 0;margin-top:14px;font-size:14px}
#healthSummary{margin:0 0 18px;padding:14px 18px;border-radius:12px;background:#eef4f1}
#healthSummary[data-state=ok]{background:#e4f8dc;color:#195833}
#healthSummary[data-state=degraded],#healthSummary[data-state=unavailable]{background:#fff0d9;color:#83450c}
</style>
<div id="workforce" hidden>
<form id="workFilters"><input type="search" id="workSearch" placeholder="Search by company name" aria-label="Company name" maxlength="255"><button class="primary">Search</button><button type="button" class="link" id="workClear">Clear</button></form>
<div id="workTable" class="panel" hidden>
<table aria-label="Company workforce"><thead><tr><th>Company</th><th>Employees</th><th>Managers</th><th>Inactive users</th></tr></thead><tbody id="workRows"></tbody></table>
</div>
<div class="pager"><span id="workCount" role="status"></span><button id="workPrev">Previous</button><button id="workNext">Next</button></div>
<p>Employee and manager counts include disabled accounts. Inactive users include disabled administrators, employees and managers.</p>
</div>
<div id="health" hidden>
<p id="healthSummary" role="status"></p>
<div id="healthCards"></div>
</div>
