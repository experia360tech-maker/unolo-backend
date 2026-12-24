const supportPath = 'support/tickets';
const supportFilters = el('supportFilters'), supportText = el('supportText');
let supportPage = 1, supportQuery = new URLSearchParams(), supportTicket, messagePage = 1;
const supportButtons = ['supportReply','supportResolve','supportReopen','supportOlder','supportNewer'];
function clearSupport() {
    supportFilters.reset();
    supportQuery = new URLSearchParams();
    supportTicket = null;
    supportText.value = '';
    for (const id of ['supportRows','supportSubject','supportMeta','supportMessages','supportFeedback','supportHistory','supportCount','supportState']) el(id).replaceChildren();
}
function supportBadge(status) {
    const colors = {open:'openTicket',in_progress:'workingTicket',resolved:''};
    return node('i',status.replace('_',' '),'badge '+colors[status]);
}
function refreshSupport() {
    if (supportTicket) loadThread(messagePage);
    else loadSupport(supportPage);
}
function loadSupport(number) {
    supportTicket = null;
    supportText.value = '';
    supportText.setCustomValidity('');
    el('supportThread').hidden = true;
    el('supportInbox').hidden = false;
    el('supportRows').replaceChildren();
    el('supportCount').textContent = '';
    el('supportNext').disabled = el('supportPrev').disabled = true;
    const params = new URLSearchParams(supportQuery);
    params.set('page',number);
    platformTask(token => api(supportPath+'?'+params,token), result => {
        if (!result.data.length && number > 1) return loadSupport(result.last_page);
        supportPage = number;
        el('supportCount').textContent = result.total+(result.total === 1 ? ' ticket' : ' tickets')+' · Page '+number+' of '+result.last_page;
        el('supportPrev').disabled = number === 1;
        el('supportNext').disabled = number >= result.last_page;
        if (!result.total) el('supportRows').append(node('p',supportQuery.size ? 'No tickets match these filters.' : 'No company support tickets yet.'));
        for (const item of result.data) {
            const row = node('button','','entry');
            const title = node('div','');
            title.append(node('strong',item.subject),node('small','Ticket #'+item.id+' · Company #'+item.company_id));
            row.append(title,node('div',item.company),node('time',item.updated_at.slice(0,16)),supportBadge(item.status),node('em','›'));
            row.onclick = () => {
                supportTicket = item;
                el('supportInbox').hidden = true;
                el('supportThread').hidden = false;
                el('supportSubject').textContent = item.subject;
                el('supportMeta').textContent = item.company+' · Company #'+item.company_id+' · Ticket #'+item.id;
                el('supportState').replaceChildren();
                el('supportMessages').replaceChildren();
                el('supportHistory').textContent = '';
                el('supportCompose').hidden = true;
                window.scrollTo(0,0);
                loadThread(1);
            };
            el('supportRows').append(row);
        }
    });
}
function loadThread(number, feedback = '') {
    const ticket = supportTicket;
    for (const id of supportButtons) el(id).disabled = true;
    el('supportFeedback').textContent = feedback;
    platformTask(token => api(supportPath+'/'+ticket.id+'?page='+number,token), result => {
        const messages = result.messages;
        messagePage = number;
        el('supportState').replaceChildren(supportBadge(result.ticket.status));
        el('supportHistory').textContent = messages.total+(messages.total === 1 ? ' message' : ' messages')+' · Page '+number+' of '+messages.last_page;
        for (const id of supportButtons) el(id).disabled = false;
        el('supportOlder').disabled = number >= messages.last_page;
        el('supportNewer').disabled = number === 1;
        const list = el('supportMessages');
        list.replaceChildren();
        const events = {opened:'Opened',reply:'Reply',resolve:'Resolved',reopen:'Reopened'};
        for (const message of messages.data.reverse()) {
            const operator = message.super_admin_id;
            const entry = node('article','',operator ? 'operator' : '');
            const heading = node('header','');
            heading.append(node('strong',operator ? 'Super Admin #'+operator : 'Company admin #'+message.user_id),
                node('span',events[message.event]),node('time',message.created_at));
            entry.append(heading,node('p',message.message));
            list.append(entry);
        }
        list.scrollTop = list.scrollHeight;
        const resolved = result.ticket.status === 'resolved';
        el('supportCompose').hidden = number !== 1;
        el('supportReply').hidden = el('supportResolve').hidden = resolved;
        el('supportReopen').hidden = !resolved;
        el('supportPrompt').textContent = resolved ? 'Reason for reopening' : 'Reply or resolution';
        supportText.placeholder = resolved ? 'Explain why this ticket needs more work…' : 'Write a message visible to the company…';
    });
}
supportFilters.onsubmit = event => {
    event.preventDefault();
    supportQuery = new URLSearchParams([...new FormData(supportFilters)].filter(([,value]) => value));
    loadSupport(1);
};
supportFilters.onreset = () => {
    supportQuery = new URLSearchParams();
    if (screenName === 'support') loadSupport(1);
};
el('supportPrev').onclick = () => loadSupport(supportPage-1);
el('supportNext').onclick = () => loadSupport(supportPage+1);
el('supportBack').onclick = () => loadSupport(supportPage);
el('supportOlder').onclick = () => loadThread(messagePage+1);
el('supportNewer').onclick = () => loadThread(messagePage-1);
supportText.oninput = () => supportText.setCustomValidity('');
el('supportCompose').onsubmit = async event => {
    event.preventDefault();
    const action = event.submitter?.value;
    if (!action || event.submitter.hidden || event.submitter.disabled) return;
    const message = supportText.value.trim();
    if (!message) {
        supportText.setCustomValidity('Enter a message.');
        return supportText.reportValidity();
    }
    const ticket = supportTicket;
    const feedback = {reply:'Reply sent.',resolve:'Ticket resolved.',reopen:'Ticket reopened.'};
    for (const id of supportButtons) el(id).disabled = true;
    supportText.readOnly = true;
    el('supportFeedback').textContent = '';
    let saved = false;
    await platformTask(token => api(supportPath+'/'+ticket.id+'/'+action,token,{message},'POST'), () => {
        saved = true;
        supportText.value = '';
        loadThread(1,feedback[action]);
    });
    supportText.readOnly = false;
    if (!saved && supportTicket === ticket) {
        for (const id of ['supportReply','supportResolve','supportReopen']) el(id).disabled = false;
        el('supportFeedback').textContent = el('error').textContent;
    }
};
