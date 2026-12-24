const eventNames = {
    login:'Sign-in', login_failed:'Failed sign-in', logout:'Sign-out', registration:'Registration',
    write:'Write', write_failed:'Failed write', admin_create:'Create admin', admin_update:'Update admin',
    password_change:'Change own password', admin_password_reset:'Reset admin password',
    support_reply:'Reply to ticket', support_resolve:'Resolve ticket', support_reopen:'Reopen ticket',
    company_create:'Register company', company_delete:'Delete company', company_restore:'Restore company',
    access_change:'Access change attempt', suspend:'Suspend company', reactivate:'Reactivate company'
};
const sources = {company:'Company API', platform:'Platform API', access:'Access history'};
const auditForm = el('auditFilters');
let auditPage = 1, auditQuery = new URLSearchParams();
for (const [key,title] of Object.entries(eventNames)) el('eventFilter').add(new Option(title,key));
function clearAudit() {
    el('auditDetail').close();
    el('auditFields').replaceChildren();
    el('auditRows').replaceChildren();
    auditForm.reset();
    auditQuery = new URLSearchParams();
}
function loadAudit(number) {
    const params = new URLSearchParams(auditQuery);
    params.set('page', number);
    el('auditPrev').disabled = el('auditNext').disabled = true;
    el('auditRows').replaceChildren();
    el('auditCount').textContent = '';
    platformTask(token => api('audit-logs?'+params,token), result => {
        auditPage = number;
        el('auditPrev').disabled = number === 1;
        el('auditNext').disabled = number >= result.last_page;
        el('auditCount').textContent = result.total+(result.total === 1 ? ' event · Page ' : ' events · Page ')+number+' of '+result.last_page;
        if (!result.data.length) el('auditRows').append(node('p','No events match these filters.'));
        for (const item of result.data) {
            const row = node('button','','entry');
            const action = node('div','');
            action.append(node('strong',eventNames[item.event] ?? item.event),node('span',sources[item.source]+' · '+item.resource));
            const who = node('div',item.actor ?? 'Unknown account');
            who.append(node('span',item.company ?? (item.company_id ? 'Company #'+item.company_id : 'Platform')));
            const time = node('time',item.created_at.slice(0,10));
            time.append(node('span',item.created_at.slice(11,19)+' UTC'));
            const ok = item.http_status >= 200 && item.http_status < 300;
            row.append(action,who,time,node('i',(ok?'Success':'Failed')+' '+item.http_status,ok?'badge':'badge suspended'));
            row.onclick = () => platformTask(token => api('audit-logs/'+item.source+'/'+item.id,token),showAudit);
            el('auditRows').append(row);
        }
    });
}
function showAudit(item) {
    el('auditTitle').textContent = eventNames[item.event] ?? item.event;
    const fields = {
        Event:sources[item.source]+' #'+item.id, Time:item.created_at+' UTC',
        Actor:(item.actor ?? 'Unknown account')+(item.actor_id ? ' #'+item.actor_id : ''),
        Company:item.company_id ? (item.company ?? 'Unknown')+' #'+item.company_id : null,
        Request:item.method+' /'+item.route, 'HTTP status':item.http_status,
        'Record ID':item.record_id, 'Result IDs':item.result_ids?.join(', '),
        'Result status':item.result_status, Reason:item.reason
    };
    el('auditFields').replaceChildren();
    for (const [key,value] of Object.entries(fields)) {
        if (value != null && value !== '') el('auditFields').append(node('dt',key),node('dd',value));
    }
    el('auditDetail').showModal();
}
el('auditClose').onclick = () => el('auditDetail').close();
el('auditPrev').onclick = () => loadAudit(auditPage-1);
el('auditNext').onclick = () => loadAudit(auditPage+1);
auditForm.onsubmit = event => {
    event.preventDefault();
    const filters = new URLSearchParams();
    for (const [key,value] of new FormData(auditForm)) if (value.trim()) filters.set(key,value.trim());
    if (filters.has('from') && filters.has('to') && filters.get('from') > filters.get('to')) {
        el('error').textContent = 'Choose an end date on or after the start date.';
        return;
    }
    auditQuery = filters;
    loadAudit(1);
};
auditForm.onreset = () => {
    auditQuery = new URLSearchParams();
    if (screenName === 'audit' && !el('profile').hidden && sessionStorage.getItem(key)) loadAudit(1);
};
