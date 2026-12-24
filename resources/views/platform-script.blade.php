let screenName, selectedCompany, adminPage = 1;
const editor = el('editor');
const nav = [...document.querySelectorAll('#rail [data-page]')];
const introductions = {
    dashboard:'Review company registrations and administrator access across FieldSphere.',
    directory:'Find a company, view its administrators, or change its access to FieldSphere.',
    accounts:'Create administrator accounts and manage who can sign in to each company.',
    workforce:'Compare employee and manager counts across companies, including suspended companies.',
    health:'Review API performance, database connectivity and failed jobs. Refresh for the latest readings.',
    analytics:'Explore company registrations and sign-in activity over time.',
    support:'Review company tickets, reply to administrators and resolve requests.',
    audit:'Review account activity, company access changes and API results.'
};
el('collapseRail').onclick = () => {
    const compact = el('profile').classList.toggle('compact');
    el('collapseRail').setAttribute('aria-expanded',String(!compact));
    el('collapseRail').setAttribute('aria-label',compact ? 'Expand navigation' : 'Collapse navigation');
};
el('clearScope').onclick = () => navigate('accounts');
el('refreshView').onclick = () => {
    if (screenName === 'company') loadCompany(companyIdFromUrl());
    if (screenName === 'directory') loadCompanies(page);
    if (screenName === 'accounts') loadAdmins(adminPage);
    if (screenName === 'dashboard') loadDashboard();
    if (screenName === 'workforce') loadWorkforce(workPage);
    if (screenName === 'health') loadHealth();
    if (screenName === 'analytics') loadAnalytics();
    if (screenName === 'support') refreshSupport();
    if (screenName === 'audit') loadAudit(auditPage);
};
for (const button of nav) {
    const label = button.textContent.trim();
    button.title = label;
    button.setAttribute('aria-label',label);
}
function menu(open) {
    el('profile').classList.toggle('open', open);
    el('menu').setAttribute('aria-expanded', String(open));
}
el('menu').onclick = () => menu(true);
el('shade').onclick = el('hideMenu').onclick = () => menu(false);
document.addEventListener('keydown', event => { if (event.key === 'Escape') menu(false); });
function resetPlatform() {
    screenName = null;
    clearSupport();
    clearAudit();
    resetAnalytics();
    resetMonitoring();
    menu(false);
    el('identity').open = false;
    el('passwordDialog').close();
    editor.close();
    el('adminForm').reset();
    el('adminFilters').reset();
    for (const id of ['recent','adminList','tenant','scope','initials','adminError']) el(id).replaceChildren();
}
function navigate(target, company = null, preserve = false) {
    const details = target === 'company';
    if (!details && companyIdFromUrl()) history.replaceState({originPage:target}, '', location.pathname+location.search);
    el('company').hidden = !details;
    el('pageHeading').hidden = el('pageIntro').hidden = details;
    revision++;
    screenName = target;
    el('adminNotice').hidden = true;
    el('pageIntro').textContent = introductions[target] ?? '';
    el('addAdmin').hidden = target !== 'accounts';
    menu(false);
    el('identity').open = false;
    el('error').textContent = '';
    for (const item of nav) {
        const active = item.dataset.page === target;
        el(item.dataset.page).hidden = !active;
        item.setAttribute('aria-current', active || (details && item.dataset.page === 'directory') ? 'page' : 'false');
        if (active) el('pageTitle').textContent = item.textContent;
    }
    window.scrollTo(0,0);
    if (details) loadCompany(company);
    if (target === 'dashboard') loadDashboard();
    if (target === 'workforce') {
        if (!preserve) el('workFilters').reset();
        loadWorkforce(preserve ? workPage : 1);
    }
    if (target === 'health') loadHealth();
    if (target === 'analytics') loadAnalytics();
    if (target === 'support') loadSupport(1);
    if (target === 'audit') loadAudit(1);
    if (target === 'directory') {
        if (!preserve) el('filters').reset();
        if (company === 'suspended') el('state').value = 'suspended';
        loadCompanies(preserve ? page : 1);
    }
    if (target === 'accounts') {
        selectedCompany = company;
        el('adminScope').hidden = !company;
        el('scope').textContent = company ? company.name : 'All companies';
        el('adminFilters').reset();
        loadAdmins(1);
    }
}
nav.forEach(item => item.onclick = () => navigate(item.dataset.page));
el('viewAll').onclick = el('allCompanies').onclick = () => navigate('directory');
el('allAdmins').onclick = () => navigate('accounts');
el('suspendedCompanies').onclick = () => navigate('directory','suspended');
for (const [id,index] of [['allCompanies',1],['allAdmins',2],['suspendedCompanies',1]]) {
    el(id).prepend(nav[index].querySelector('svg').cloneNode(true));
}

async function platformTask(task, done) {
    const current = ++revision;
    el('error').textContent = el('adminError').textContent = '';
    try {
        const result = await task(JSON.parse(sessionStorage.getItem(key)).token);
        if (current === revision) done(result);
    } catch (error) {
        if (current !== revision) return;
        if ([401,403].includes(error)) return signInScreen('Session unavailable. Please sign in again.');
        el(editor.open ? 'adminError' : 'error').textContent = error === 404 ? (screenName === 'support' ? 'Ticket no longer available.' : 'Company or admin no longer available.')
            : error instanceof Error && !(error instanceof TypeError) ? error.message : 'Unable to complete the request. Please try again.';
    }
}
function loadDashboard() {
    el('recent').replaceChildren();
    for (const id of ['totalCompanies','totalAdmins','totalSuspended','enabledCount','disabledCount','percent']) el(id).textContent = '—';
    el('ring').style.background = '#e4ebe8';
    platformTask(token => api('dashboard', token), data => {
        const enabled = data.admins - data.disabled;
        const percent = data.admins ? Math.round(enabled * 100 / data.admins) : 0;
        el('totalCompanies').textContent = data.companies;
        el('totalAdmins').textContent = data.admins;
        el('totalSuspended').textContent = data.suspended;
        el('enabledCount').textContent = enabled;
        el('disabledCount').textContent = data.disabled;
        el('percent').textContent = percent+'%';
        if (data.admins) el('ring').style.background = 'conic-gradient(#12836b '+percent+'%,#e6a452 0)';
        for (const company of data.recent) {
            const row = node('button','','entry');
            const title = node('strong',company.name);
            title.prepend(node('b', company.name.slice(0,2).toUpperCase()));
            row.append(title,node('i', company.status, 'badge '+company.status));
            row.onclick = () => openCompany(company.id);
            el('recent').append(row);
        }
        if (!data.recent.length) el('recent').textContent = 'No companies registered.';
    });
}

function loadAdmins(number) {
    const params = new URLSearchParams({search:el('adminSearch').value.trim(), status:el('adminState').value, page:number});
    if (selectedCompany) params.set('company_id',selectedCompany.id);
    el('adminList').replaceChildren();
    el('adminCount').textContent = '';
    el('adminPrev').disabled = el('adminNext').disabled = true;
    el('addAdmin').disabled = true;
    platformTask(token => api('company-admins?'+params,token), result => {
        el('addAdmin').disabled = false;
        if (!result.data.length && number > 1) return loadAdmins(1);
        adminPage = number;
        el('adminCount').textContent = result.total+' total · Page '+number+' of '+result.last_page;
        el('adminPrev').disabled = number <= 1;
        el('adminNext').disabled = number >= result.last_page;
        for (const user of result.data) {
            const row = node('button','','entry');
            const title = node('div','');
            title.append(node('strong',user.name),node('span',user.email));
            const tenant = node('div',user.company);
            if (user.company_status === 'suspended') tenant.append(node('span','Company suspended'));
            row.append(title,tenant,node('i',user.is_active?'Enabled':'Disabled',user.is_active?'badge':'badge suspended'),node('em','⋮'));
            row.onclick = () => editAdmin(user);
            el('adminList').append(row);
        }
        if (!result.data.length) el('adminList').append(node('p','No admins found.'));
    });
}
el('adminFilters').onsubmit = event => { event.preventDefault(); loadAdmins(1); };
el('adminState').onchange = () => loadAdmins(1);
el('adminPrev').onclick = () => loadAdmins(adminPage-1);
el('adminNext').onclick = () => loadAdmins(adminPage+1);
el('cancelAdmin').onclick = () => editor.close();
editor.oncancel = event => { if (el('saveAdmin').disabled) event.preventDefault(); };
editor.onclose = () => { el('adminForm').reset(); el('adminForm').onsubmit = null; };
el('addAdmin').onclick = () => editAdmin(null);

function editAdmin(user) {
    el('adminForm').reset();
    el('adminError').textContent = '';
    const select = el('tenant');
    select.replaceChildren();
    select.disabled = !!(user || selectedCompany);
    el('saveAdmin').disabled = false;
    if (select.disabled) {
        select.add(new Option(user?.company ?? selectedCompany.name, user?.company_id ?? selectedCompany.id));
    } else {
        select.add(new Option('Select a company',''));
        platformTask(async token => {
            const companies = [];
            let result;
            do {
                result = await api('companies?page='+(result ? result.current_page+1 : 1),token);
                companies.push(...result.data);
            } while (result.current_page < result.last_page && editor.open);
            return companies;
        }, companies => {
            for (const c of companies) select.add(new Option(c.name+' (#'+c.id+')',c.id));
        });
    }
    el('adminName').value = user?.name ?? '';
    el('adminEmail').value = user?.email ?? '';
    el('passwordLabel').textContent = user ? 'New password' : 'Password';
    el('resetAdminPassword').hidden = !user;
    el('enabledLabel').hidden = !user;
    el('enabled').checked = user ? user.is_active : true;
    let resetting = false;
    function displayEditor(reset) {
        resetting = reset;
        const needsPassword = reset || !user;
        el('editorTitle').textContent = reset ? 'Reset password' : user ? 'Edit admin' : 'Add admin';
        el('accountFields').hidden = el('accountFields').disabled = reset;
        el('resetTarget').hidden = el('backToAdmin').hidden = !reset;
        el('saveAdmin').textContent = reset ? 'Reset password' : user ? 'Save changes' : 'Add admin';
        el('adminSecrets').hidden = !needsPassword;
        el('newPassword').required = el('confirmation').required = needsPassword;
        el('newPassword').disabled = el('confirmation').disabled = !needsPassword;
        el('newPassword').value = el('confirmation').value = '';
        maskSecrets(el('adminSecrets'));
        el('adminError').textContent = '';
        el('warning').textContent = reset ? 'This revokes the admin’s API tokens. Share the new password with them securely.'
            : user ? 'Changing email or access revokes existing API tokens.' : 'This account will have admin access to the selected company.';
        if (reset) {
            el('resetInitials').textContent = user.name.trim().split(/\s+/).map(word => word[0]).join('').slice(0,2).toUpperCase();
            el('targetName').textContent = user.name;
            el('targetEmail').textContent = user.email;
            el('targetCompany').textContent = user.company;
            el('newPassword').focus();
        }
        editor.scrollTop = 0;
    }
    displayEditor(false);
    el('resetAdminPassword').onclick = () => displayEditor(true);
    el('backToAdmin').onclick = () => {
        displayEditor(false);
        el('resetAdminPassword').focus();
    };
    el('adminForm').onsubmit = async event => {
        event.preventDefault();
        const data = {};
        const name = el('adminName').value.trim(), email = el('adminEmail').value.trim();
        if (!resetting && name !== user?.name) data.name = name;
        if (!resetting && email !== user?.email) data.email = email;
        if (!el('adminSecrets').hidden) {
            data.password = el('newPassword').value;
            data.password_confirmation = el('confirmation').value;
            if (data.password !== data.password_confirmation) {
                el('adminError').textContent = 'The passwords do not match.';
                el('confirmation').focus();
                return;
            }
        }
        if (!resetting && user && user.is_active !== el('enabled').checked) data.is_active = el('enabled').checked;
        if (!Object.keys(data).length) return editor.close();
        if (data.is_active === false && !confirm('Disable '+user.email+' and revoke their API tokens?')) return;
        const path = 'companies/'+select.value+'/admins'+(user ? '/'+user.id : '');
        el('backToAdmin').disabled = el('resetAdminPassword').disabled = el('saveAdmin').disabled = el('cancelAdmin').disabled = true;
        await platformTask(token => api(path,token,data,user?'PATCH':'POST'), () => {
            editor.close();
            el('adminNotice').hidden = false;
            el('adminNotice').textContent = !user ? 'Admin created.' : data.password ? 'Password reset for '+user.email+'.' : 'Admin updated.';
            if (!user) el('adminFilters').reset();
            loadAdmins(user ? adminPage : 1);
        });
        el('backToAdmin').disabled = el('resetAdminPassword').disabled = el('saveAdmin').disabled = el('cancelAdmin').disabled = false;
    };
    editor.showModal();
}

const passwordDialog = el('passwordDialog');
el('changeOwnPassword').onclick = () => {
    el('identity').open = false;
    el('passwordError').textContent = '';
    el('passwordUsername').value = el('address').textContent;
    passwordDialog.showModal();
};
el('cancelPassword').onclick = () => passwordDialog.close();
passwordDialog.onclose = () => el('passwordForm').reset();
passwordDialog.oncancel = event => { if (el('submitPassword').disabled) event.preventDefault(); };
el('passwordForm').onsubmit = async event => {
    event.preventDefault();
    const error = el('passwordError');
    const password = el('nextSecret').value;
    if (password !== el('repeatSecret').value) {
        error.textContent = 'The new passwords do not match.';
        return;
    }
    el('submitPassword').disabled = el('cancelPassword').disabled = true;
    error.textContent = '';
    try {
        const session = JSON.parse(sessionStorage.getItem(key));
        const result = await api('password',session.token,{
            current_password:el('currentSecret').value,
            password, password_confirmation:el('repeatSecret').value
        },'PATCH');
        signInScreen();
        el('status').textContent = result.message;
        el('email').focus();
    } catch (code) {
        if (code === 401 || code === 403) return signInScreen('Session unavailable. Please sign in again.');
        error.textContent = code === 429 ? 'Too many attempts. Try again in a minute.'
            : code instanceof Error && !(code instanceof TypeError) ? code.message : 'Unable to confirm the password change. Try signing in again.';
    } finally {
        el('submitPassword').disabled = el('cancelPassword').disabled = false;
    }
};
