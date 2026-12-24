<style>
#analytics .split{gap:12px;flex-wrap:wrap}
#periods{display:flex;gap:4px;background:#e3ece7;border-radius:12px;padding:4px}
#periods button,#exportDaily{border-radius:9px;font-size:14px;font-weight:600;padding:10px 14px}
#periods button[aria-pressed=true]{background:white;box-shadow:0 1px 5px #09312414}
#exportDaily{background:#095346;color:white}
#analytics .panel{margin-top:18px}
#windowLabel,#analytics p{font-size:13px;color:#526c64;margin:14px 0 0}
#series{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:26px}
#series button{display:block;text-align:left;padding:16px;background:#f4f7f6;border-radius:12px;font-size:14px}
#series button[aria-pressed=true]{background:#095346;color:#fff}
#series strong{display:block;font-size:30px;line-height:1.2;margin-top:6px}
#dailyBars{display:flex;align-items:stretch;height:190px;margin:18px 0 8px;background:linear-gradient(#e4ebe8 1px,transparent 1px) 0 0 /100% 25%;border-bottom:1px solid #b4c7bf}
#dailyBars button{flex:1;min-width:0;align-items:end;padding:0 1px}
#dailyBars button:hover,#dailyBars button:focus-visible{background:#e1f1e8}
#dailyBars span{display:block;width:100%;max-width:46px;background:#12836b;border-radius:5px 5px 0 0}
#dailyBars button:hover span,#dailyBars button:focus-visible span{background:#085348}
#analytics output,.dates,#reach{font-size:13px;color:#47665c}
#analytics output{font-variant-numeric:tabular-nums}
#rankings .entry{grid-template-columns:minmax(0,1fr) auto auto;padding:15px 0;overflow-wrap:anywhere}
#rankings .entry strong{grid-column:auto}
#rankings .entry span{display:inline}
@media(max-width:650px){
#periods button,#exportDaily{font-size:12px;padding:8px}
#series{gap:5px}
#series button{font-size:12px;padding:9px;overflow-wrap:anywhere}
#series strong{font-size:23px}
#rankings .entry strong{grid-column:1/-1}
#dailyBars button{padding:0}
}
</style>
<div id="analytics" hidden>
<div class="split">
<div id="periods" aria-label="Reporting period" role="group">
@foreach ([7,30,90] as $days)
<button data-days="{{ $days }}">{{ $days }} days</button>
@endforeach
</div>
<button id="exportDaily" disabled><svg viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 15v6h16v-6"/></svg>Export CSV</button>
</div>
<div id="windowLabel" role="status"></div>
<div id="reportBody" hidden>
<div class="panel">
<div id="series" role="group" aria-label="Daily metric">
<button data-series="logins">Sign-ins<strong></strong></button>
<button data-series="registrations">Registrations<strong></strong></button>
<button data-series="failed">Failed sign-ins<strong></strong></button>
</div>
<div class="split"><h3 id="plotTitle"></h3><output id="reading"></output></div>
<div id="dailyBars" role="group" aria-labelledby="plotTitle"></div>
<div class="split dates"><span id="firstDay"></span><span id="lastDay"></span></div>
<p>Sign-ins cover recorded company API activity. Failures include known accounts only. Registrations exclude companies with no creation date.</p>
</div>
<div class="panel"><div class="split"><h3>Top companies by sign-ins</h3><span id="reach"></span></div>
<div id="rankings"></div></div>
</div>
</div>
