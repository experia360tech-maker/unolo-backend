let report, period = 30, metric = 'logins';
const labels = {logins:'sign-ins', registrations:'registrations', failed:'failed sign-ins'};
const reportDate = date => new Date(date+'T00:00:00Z').toLocaleDateString('en-GB',{day:'numeric',month:'short',year:'numeric',timeZone:'UTC'});
function resetAnalytics() {
    report = null;
    el('exportDaily').disabled = true;
    el('reportBody').hidden = true;
    el('dailyBars').replaceChildren();
    el('rankings').replaceChildren();
}
async function loadAnalytics() {
    resetAnalytics();
    el('windowLabel').textContent = 'Loading activity…';
    for (const button of el('periods').children) button.setAttribute('aria-pressed', Number(button.dataset.days) === period);
    await platformTask(token => api('analytics?days='+period,token), data => {
        report = data;
        el('windowLabel').textContent = reportDate(data.from)+' – '+reportDate(data.to)+' · UTC · Includes today so far';
        el('firstDay').textContent = reportDate(data.from);
        el('lastDay').textContent = reportDate(data.to);
        el('reportBody').hidden = false;
        el('exportDaily').disabled = false;
        drawSeries();
        const count = data.totals.companies_with_logins;
        el('reach').textContent = count + (count === 1 ? ' company' : ' companies')+' with sign-ins';
        for (const company of data.top_companies) {
            const row = node('button','','entry');
            row.append(node('strong',company.name),node('span',company.users+(company.users===1?' user':' users')),
                node('span',company.logins+(company.logins===1?' sign-in':' sign-ins')));
            row.onclick = () => openCompany(company.id);
            el('rankings').append(row);
        }
        if (!count) el('rankings').append(node('p','No successful sign-ins recorded in this period.'));
    });
    if (!report && screenName === 'analytics') el('windowLabel').textContent = 'Select a period to retry.';
}
function drawSeries() {
    for (const button of el('series').children) {
        button.setAttribute('aria-pressed',button.dataset.series === metric);
        button.querySelector('strong').textContent = report.totals[button.dataset.series].toLocaleString();
    }
    const max = Math.max(...report.daily.map(day => day[metric]));
    el('plotTitle').textContent = 'Daily '+labels[metric];
    el('reading').textContent = max ? 'Peak day · '+max.toLocaleString() : 'No activity recorded';
    el('dailyBars').replaceChildren();
    for (const day of report.daily) {
        const bar = node('button','');
        const value = day[metric];
        const text = reportDate(day.date)+' · '+value.toLocaleString();
        bar.setAttribute('aria-label',text+' '+labels[metric]);
        bar.onfocus = bar.onpointerenter = bar.onclick = () => el('reading').textContent = text;
        const fill = node('span','');
        fill.style.height = value ? Math.max(1.5, value/max*100)+'%' : '0';
        bar.append(fill);
        el('dailyBars').append(bar);
    }
}
for (const button of el('periods').children) button.onclick = () => {
    period = Number(button.dataset.days);
    loadAnalytics();
};
for (const button of el('series').children) button.onclick = () => {
    metric = button.dataset.series;
    drawSeries();
};
el('exportDaily').onclick = () => {
    if (!report) return;
    const rows = ['date_utc,registrations,sign_ins,known_account_failures',
        ...report.daily.map(day => [day.date,day.registrations,day.logins,day.failed].join(','))];
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([rows.join('\r\n')],{type:'text/csv;charset=utf-8'}));
    link.download = 'fieldsphere-'+report.from+'-'+report.to+'.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href),1000);
};
