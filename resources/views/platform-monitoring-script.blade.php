let workPage = 1;
function resetMonitoring() {
    el('workFilters').reset();
    workPage = 1;
    for (const id of ['workRows','workCount','healthSummary','healthCards']) el(id).replaceChildren();
}
el('workFilters').onsubmit = event => {
    event.preventDefault();
    loadWorkforce(1);
};
el('workClear').onclick = () => {
    el('workFilters').reset();
    loadWorkforce(1);
};
el('workPrev').onclick = () => loadWorkforce(workPage - 1);
el('workNext').onclick = () => loadWorkforce(workPage + 1);
async function loadWorkforce(number) {
    workPage = number;
    const params = new URLSearchParams({page:number, search:el('workSearch').value.trim()});
    el('workPrev').disabled = el('workNext').disabled = el('workTable').hidden = true;
    el('workRows').replaceChildren();
    const count = el('workCount');
    count.textContent = 'Loading companies…';
    await platformTask(token => api('employee-overview?'+params, token), result => {
        for (const company of result.data) {
            const row = node('tr','');
            const title = node('td','');
            const link = node('button',company.name);
            link.onclick = () => openCompany(company.id);
            title.append(link,node('small',company.status));
            row.append(title);
            for (const value of [company.employees_count, company.managers_count, company.inactive_users_count]) {
                row.append(node('td',Number(value).toLocaleString()));
            }
            el('workRows').append(row);
        }
        el('workTable').hidden = !result.data.length;
        count.textContent = result.data.length ? result.from+'–'+result.to+' of '+result.total : 'No companies found';
        el('workPrev').disabled = result.current_page <= 1;
        el('workNext').disabled = result.current_page >= result.last_page;
    });
    if (screenName === 'workforce' && el('error').textContent) count.textContent = 'Refresh to retry';
}
function healthCard(title, value, caption, details) {
    const card = node('section','','panel');
    card.append(node('h3',title),node('strong',value),node('p',caption));
    for (const [label, reading] of details) {
        const line = node('div','','split');
        line.append(node('span',label),node('b',reading ?? '—'));
        card.append(line);
    }
    el('healthCards').append(card);
}
async function loadHealth() {
    const summary = el('healthSummary');
    summary.dataset.state = '';
    summary.textContent = 'Checking system health…';
    el('healthCards').replaceChildren();
    await platformTask(token => api('system-health',token), ({status,api,database,failed_jobs:jobs}) => {
        summary.dataset.state = status;
        const label = {ok:'Operational',degraded:'Degraded',unavailable:'Unavailable'}[status];
        summary.textContent = label+' · Checked at '+new Date().toLocaleTimeString();
        healthCard('API performance', api?.average_ms != null ? api.average_ms+' ms' : api ? 'No samples' : 'Unavailable',
            api ? 'Average response time · Last '+api.window_minutes+' minutes' : 'Timing data unavailable',
            [['Requests',api?.requests],['Server errors (5xx)',api?.server_errors]]);
        healthCard('Database',database.connected ? 'Connected' : 'Disconnected','Connection check',
            [['Query latency',database.connected ? database.latency_ms+' ms' : null]]);
        healthCard('Failed jobs',jobs?.total ?? 'Unavailable','Retained failures',[['Last 24 hours',jobs?.last_24h]]);
    });
    if (screenName === 'health' && el('error').textContent) summary.textContent = 'Health check failed. Refresh to retry.';
}
