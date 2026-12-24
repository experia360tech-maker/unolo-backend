let page = 1, revision = 0;
const companyIdFromUrl = () => location.hash.match(/^#\/companies\/(\d+)$/)?.[1];
function openCompany(id) {
    history.replaceState({originPage:screenName}, '');
    history.pushState({companyId:id}, '', '#/companies/'+id);
    navigate('company', id);
}
window.addEventListener('popstate', () => {
    if (el('profile').hidden) return;
    const id = companyIdFromUrl();
    if (id) navigate('company', id);
    else navigate(history.state?.originPage ?? 'directory', null, true);
});
el('backCompanies').onclick = () => navigate('directory',null,true);
function loadCompany(id) {
    el('companyBody').hidden = true;
    el('title').textContent = 'Company details';
    el('badge').hidden = true;
    el('registered').textContent = 'Loading…';
    companyRequest('/'+id, showCompany);
}
function resetCompanies() {
    revision++;
    resetPlatform();
    el('company').hidden = true;
    document.body.classList.remove('console');
    el('directory').hidden = true;
    el('filters').reset();
    el('change').reset();
    for (const id of ['records','title','admins','history','registered','problem']) el(id).replaceChildren();
}
function node(tag, value, className = '') {
    const item = document.createElement(tag);
    item.className = className;
    item.textContent = value;
    return item;
}
async function companyRequest(path, done, body) {
    const current = ++revision;
    el('error').textContent = el('problem').textContent = '';
    try {
        const data = await api('companies' + path, JSON.parse(sessionStorage.getItem(key)).token, body);
        if (current === revision) done(data);
    } catch (code) {
        if (current !== revision) return;
        if (code === 401 || code === 403) return signInScreen('Session unavailable. Please sign in again.');
        const message = code === 409 ? 'Access already changed. Close and refresh the list.'
            : code === 404 ? 'Company no longer available.'
            : code === 422 ? 'Check the fields and enter a valid reason.'
            : 'Could not load company data. Please try again.';
        if (screenName === 'company' && el('companyBody').hidden) el('registered').textContent = '';
        el(screenName === 'company' && !el('companyBody').hidden ? 'problem' : 'error').textContent = message;
        if (screenName === 'directory' && !el('records').querySelector('button')) el('records').replaceChildren();
    }
}
function loadCompanies(number) {
    const params = new URLSearchParams({page:number, search:el('query').value.trim(), status:el('state').value});
    el('records').replaceChildren(node('p','Loading companies…'));
    el('count').textContent = '';
    el('prev').disabled = el('next').disabled = true;
    companyRequest('?' + params, result => {
        if (!result.data.length && number > 1) return loadCompanies(1);
        page = number;
        el('count').textContent = result.total + (result.total === 1 ? ' result · Page ' : ' results · Page ') + page + ' of ' + result.last_page;
        el('prev').disabled = page === 1;
        el('next').disabled = page >= result.last_page;
        el('records').replaceChildren();
        if (!result.data.length) el('records').append(node('p','No companies match these filters.'));
        for (const company of result.data) {
            const row = node('button','','entry');
            const title = node('strong',company.name);
            const created = company.created_at ? reportDate(company.created_at.slice(0,10)) : '—';
            row.append(title,node('span','#'+company.id,'companyId'),node('span',company.accounts_count,company.accounts_count === 1 ? 'accountTotal single' : 'accountTotal'),
                node('span',company.admins_count,company.admins_count === 1 ? 'adminTotal single' : 'adminTotal'),node('span',created,'createdDate'),
                node('i',company.status,'badge '+company.status),node('em','⋮'));
            row.onclick = () => openCompany(company.id);
            el('records').append(row);
        }
    });
}
function showCompany(company) {
    el('companyBody').hidden = el('badge').hidden = false;
    el('manage').onclick = () => navigate('accounts', company);
    const suspend = company.status === 'active';
    const action = suspend ? 'Suspend' : 'Reactivate';
    el('title').textContent = company.name;
    el('title').focus({preventScroll:true});
    el('registered').textContent = 'ID ' + company.id + ' · ' + (company.created_at ? 'Registered '+company.created_at.slice(0,10) : 'Registration date unavailable');
    el('badge').textContent = company.status;
    el('badge').className = 'badge ' + company.status;
    el('admins').replaceChildren(...company.admins.map(a => node('p',a.name+' · '+a.email+(a.is_active ? '' : ' (disabled)'))));
    if (!company.admins.length) el('admins').textContent = 'No admins assigned.';
    el('history').replaceChildren(...company.changes.map(c => node('p',c.created_at+' · '+c.actor+' · '+c.status+' — '+c.reason)));
    if (!company.changes.length) el('history').textContent = 'No changes recorded.';
    el('effect').textContent = suspend ? 'Blocks all company users and revokes their API tokens.' : 'Restores access for active users. Revoked tokens stay invalid.';
    el('apply').textContent = action + ' company';
    el('apply').className = suspend ? 'primary danger' : 'primary';
    el('reason').value = '';
    el('change').onsubmit = async event => {
        event.preventDefault();
        const reason = el('reason').value.trim();
        if (!reason) return el('problem').textContent = 'Enter a reason.';
        if (!confirm(action + ' ' + company.name + '? ' + el('effect').textContent)) return;
        el('apply').disabled = true;
        await companyRequest('/'+company.id+'/status', showCompany, {
            status:suspend ? 'suspended' : 'active', reason
        });
        el('apply').disabled = false;
    };
}
el('filters').onsubmit = event => { event.preventDefault(); loadCompanies(1); };
el('state').onchange = () => loadCompanies(1);
el('prev').onclick = () => loadCompanies(page - 1);
el('next').onclick = () => loadCompanies(page + 1);
