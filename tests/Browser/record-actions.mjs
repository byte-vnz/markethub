import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {execFile, spawn} from 'node:child_process';
import {promisify} from 'node:util';

const dir = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(dir, '../..');
const origin = 'http://127.0.0.1:18895';
const debug = 'http://127.0.0.1:18897';
const run = process.env.MARKETHUB_RECORD_ACTIONS_RUN;
assert(/^[a-f0-9]{32}$/.test(run), 'Disposable run identifier missing');
const fixture = await fs.readFile(path.join(root, '.qa/record-actions', run, '.env'), 'utf8');
const password = fixture.match(/^DEMO_PASSWORD=([0-9A-F]+)\r?$/m)?.[1];
assert(password, 'Disposable fictional fixture missing');
const version = await (await fetch(debug + '/json/version')).json();
const target = (await (await fetch(debug + '/json/list')).json()).find(x => x.type === 'page');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
let id = 0;
const pending = new Map();
const errors = [];
const responses = [];
const checks = {viewports: []};
ws.onmessage = ({data}) => {
    const event = JSON.parse(data);
    if (event.id) {
        const request = pending.get(event.id);
        pending.delete(event.id);
        event.error ? request.reject(new Error(event.error.message)) : request.resolve(event.result);
    } else if (event.method === 'Runtime.exceptionThrown') {
        errors.push('Unhandled JavaScript exception');
    } else if (event.method === 'Runtime.consoleAPICalled' && event.params.type === 'error') {
        errors.push('Browser console error');
    } else if (event.method === 'Network.responseReceived') {
        const url = new URL(event.params.response.url);
        if (url.origin === origin) responses.push({path: url.pathname, status: event.params.response.status});
    }
};
function cdp(method, params = {}) {
    const requestId = ++id;
    return new Promise((resolve, reject) => {
        pending.set(requestId, {resolve, reject});
        ws.send(JSON.stringify({id: requestId, method, params}));
    });
}
async function js(expression) {
    const result = await cdp('Runtime.evaluate', {expression, returnByValue: true, awaitPromise: true});
    assert(!result.exceptionDetails, 'Browser evaluation failed');
    return result.result.value;
}
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
async function wait(condition, label) {
    for (let attempt = 0; attempt < 140; attempt++) {
        try { if (await js(condition)) return; } catch {}
        await delay(65);
    }
    throw new Error('Timed out waiting for ' + label);
}
async function go(route) {
    const url = origin + route;
    const result = await cdp('Page.navigate', {url});
    assert(!result.errorText, 'Navigation failed');
    await wait(`document.readyState==='complete' && location.href===${JSON.stringify(url)}`, route);
}
async function set(selector, value) {
    await js(`(()=>{const element=document.querySelector(${JSON.stringify(selector)});element.value=${JSON.stringify(value)};element.dispatchEvent(new Event('input',{bubbles:true}));element.dispatchEvent(new Event('change',{bubbles:true}));})()`);
}
async function click(selector) { await js(`document.querySelector(${JSON.stringify(selector)}).click()`); }
async function capture(name) {
    await wait("document.readyState === 'complete' && document.fonts.status === 'loaded'", 'fonts');
    const {data} = await cdp('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});
    await fs.writeFile(path.join(root,'.qa/record-actions',name),Buffer.from(data,'base64'));
}
try {
    await cdp('Page.enable');
    await cdp('Runtime.enable');
    await cdp('Network.enable');
    await cdp('Network.clearBrowserCookies');
    const screenReader = process.env.MARKETHUB_RECORD_ACTIONS_SCREEN_READER === '1';
    if (!screenReader) {
        await cdp('Emulation.setDeviceMetricsOverride', {width: 1500, height: 1160, deviceScaleFactor: 1, mobile: false});
    }
    await cdp('Page.navigate', {url: origin + '/login'});
    await wait("document.readyState === 'complete' && ['/login','/dashboard'].includes(location.pathname)", 'session or login');
    if (await js("location.pathname === '/login'")) {
        await set('input[name=email]','payments@example.test');
        await set('input[name=password]',password);
        await click('form button');
    }
    await wait("location.pathname === '/dashboard'",'dashboard');
    if (screenReader) {
        await go('/manage/tenants/1?tab=assignments');
        await cdp('Page.bringToFront');
        const nvdaPath = path.join(root, '.qa/record-actions/nvda/portable/nvda.exe');
        await fs.access(nvdaPath);
        const runPath = path.join(root, '.qa/record-actions', run);
        const config = path.join(runPath,'nvda-config');
        const temp = path.join(runPath,'nvda-temp');
        const log = path.join(runPath,'nvda.log');
        await fs.mkdir(config, {recursive:true});
        await fs.mkdir(temp, {recursive:true});
        await fs.writeFile(path.join(config,'nvda.ini'),
            '[general]\n\tshowWelcomeDialogAtStartup = False\n\taskedAllowUsageStats = True\n\tallowUsageStats = False\n\tautoCheckForUpdates = False\n[update]\n\tautoCheck = False\n');
        const nvda = spawn(nvdaPath, ['--minimal','--disable-addons','--lang=en','--log-level=12',
            '--no-sr-flag','--config-path='+config,'--log-file='+log], {
            windowsHide:true,stdio:'ignore',env:{...process.env,TEMP:temp,TMP:temp},
        });
        try {
            await new Promise((resolve,reject)=>{nvda.once('spawn',resolve);nvda.once('error',reject);});
            let initialized = false;
            for (let attempt=0; attempt<100 && !initialized; attempt++) {
                const data = await fs.readFile(log,'utf8').catch(()=> '');
                initialized = data.includes('NVDA initialized');
                if (!initialized) await delay(500);
            }
            assert(initialized, 'NVDA startup did not finish');
            async function speech() {
                const data = await fs.readFile(log,'utf8').catch(()=> '');
                return data.split(/\r?\n/).filter(line=>line.startsWith('Speaking ')).map(line=>line.slice(9));
            }
            const excerpts = [];
            async function hear(label, criteria, action) {
                const before = (await speech()).length;
                await action();
                for (let attempt=0; attempt<25; attempt++) {
                    const lines = (await speech()).slice(before);
                    const excerpt = lines.find(line=>!line.includes('say-all:lineReached') &&
                        criteria.every(word=>line.toLowerCase().includes(word)));
                    if (excerpt) {
                        excerpts.push({check:label, speech:excerpt});
                        return;
                    }
                    await delay(300);
                }
                throw new Error('NVDA did not report: '+label);
            }
            const action = "main article [data-record-actions]:has([aria-label='More actions'])";
            const trigger = action + " [aria-label='More actions']";
            const focus = selector => js(`document.querySelector(${JSON.stringify(selector)}).focus()`);
            async function key(name) {
                assert(await js('document.hasFocus()'), 'The fictional Chrome preview must have desktop focus');
                await promisify(execFile)('powershell.exe', ['-NoProfile','-NonInteractive','-Command',
                    "(New-Object -ComObject WScript.Shell).SendKeys('{" + name + "}')"], {windowsHide:true});
            }
            await hear('direct action name and role',['view stall','link'],()=>focus(action + " a"));
            await hear('overflow name, role and collapsed state',['more actions','button','collapsed'],()=>focus(trigger));
            await hear('first overflow link on Enter',['billing history','link'],()=>key('ENTER'));
            assert(await js("document.activeElement.innerText.trim() === 'Billing history'"));
            await hear('next labelled choice on Tab',['payment history','link'],()=>key('TAB'));
            await hear('focus returns to collapsed overflow on Escape',['more actions','button','collapsed'],()=>key('ESC'));
            await go('/manage/tenants/businesses?orphaned=1');
            await hear('legacy reconciliation disclosure',['reconcile unlinked business','collapsed'],()=>focus('summary[data-action-icon="link"]'));
            await key('ENTER');
            await wait("document.querySelector('summary[data-action-icon=link]').parentElement.open", 'opened reconciliation disclosure');
            await hear('reconciliation input label',['verified tenant reference','edit'],()=>key('TAB'));
            await fs.writeFile(path.join(root,'.qa/record-actions/nvda-announcements.json'), JSON.stringify(excerpts,null,2)+'\n');
            console.log(JSON.stringify({screenReader:'NVDA', browser:version.Browser, checks:excerpts},null,2));
        } finally {
            if (nvda.exitCode === null) {
                await new Promise(resolve=> {
                    const quit = spawn(nvdaPath,['--quit'],{windowsHide:true,stdio:'ignore'});
                    quit.once('exit',resolve);
                    quit.once('error',()=>{nvda.kill();resolve();});
                });
            }
            ws.close();
        }
        process.exit(0);
    }
    const evidence = path.join(root, '.qa/record-actions');
    await fs.mkdir(evidence, {recursive: true});
    const tip = '.record-action-tooltip:not([hidden])';
    const escape = () => cdp('Input.dispatchKeyEvent', {type:'keyDown', key:'Escape', code:'Escape', windowsVirtualKeyCode:27});
    const tab = () => cdp('Input.dispatchKeyEvent', {type:'keyDown', key:'Tab', code:'Tab', windowsVirtualKeyCode:9});
    const move = (x, y) => cdp('Input.dispatchMouseEvent', {type:'mouseMoved', x, y});
    const literal = JSON.stringify;
    const read = selector => 'document.querySelector(' + literal(selector) + ')';

    async function hover(selector, label, keep = false) {
        const [x, y] = await js(`(()=>{const action=${read(selector)}; action.scrollIntoView({block:'center'}); const bounds=action.getBoundingClientRect(); return [bounds.left+bounds.width/2,bounds.top+bounds.height/2];})()`);
        await move(x,y);
        await wait(`${read(tip)}?.textContent === ${literal(label)}`, 'hover ' + label);
        await bounds(tip);
        if (keep) return;
        await move(2,2);
        await wait(`!${read(tip)}`, 'dismiss ' + label);
    }

    async function bounds(selector) {
        assert(await js(`(()=>{const node=${read(selector)}; const r=node.getBoundingClientRect(); const top=document.elementFromPoint(r.left+r.width/2,r.top+r.height/2); return r.width>0 && r.left>=0 && r.top>=0 && r.right<=document.documentElement.clientWidth && r.bottom<=innerHeight && node.contains(top);})()`), selector + ' must be visible within viewport and above other content');
    }

    async function auditActions(label, expectActions) {
        const tools = await js(`[...document.querySelectorAll('.record-action-icon')].filter(el=>el.getClientRects().length).map((el,index)=>{el.setAttribute('data-test-action',index);return {label:el.dataset.actionTip,name:el.getAttribute('aria-label')};})`);
        if (expectActions) assert(tools.length, label + ' did not render any actions');
        for (const [index, action] of tools.entries()) {
            assert(action.name && action.label, label + ' action lacks its accessible name');
            await hover(`[data-test-action="${index}"]`, action.label);
        }
        checks[label] = tools.length;
    }

    for (const [route, required] of [
        ['/manage/markets',true], ['/manage/rates',true], ['/manage/tenants',true], ['/manage/stalls',true],
        ['/manage/sections',true], ['/manage/categories',true], ['/manage/tenants/businesses',false],
        ['/manage/tenants/1?tab=businesses',true], ['/assignments',true], ['/billing',true],
        ['/payments',true], ['/contracts',true], ['/contracts/1',true], ['/staff',true],
        ['/settings/business-categories',true], ['/settings/business-categories/1/edit',true],
        ['/settings/rental-policies',true], ['/tenants/1/assignments/1/rental-overrides',true]
    ]) {
        await go(route);
        await auditActions(route, required);
    }

    await go('/manage/stalls');
    const nextPage = 'main a[href*="page=2"]';
    assert(await js(read(nextPage) + ' !== null'));
    await click(nextPage);
    await wait("location.search.includes('page=2') && document.readyState==='complete'", 'stall pagination');
    await auditActions('/manage/stalls?page=2', true);

    await go('/manage/stalls?q=TRAIN-A02');
    assert.equal(await js("document.querySelectorAll('tbody tr').length"),1);
    assert(await js("document.querySelector('tbody').textContent.includes('TRAIN-A02')"));
    const view = 'tbody a.record-action-icon';
    const viewHref = await js(`${read(view)}.getAttribute('href')`);
    await click(view);
    await wait('location.href===' + literal(viewHref), 'original stall details navigation');

    await go('/assignments');
    await click('tbody summary.record-action-icon');
    assert(await js("document.querySelector('tbody details').open"));
    await set('tbody input[name=reason]', 'Fictional test confirmation');
    await click('tbody details form button');
    await wait("document.querySelector('.swal2-cancel')?.getClientRects().length", 'assignment confirmation');
    await click('.swal2-cancel');
    await wait("!document.querySelector('.swal2-popup')", 'cancelled assignment confirmation');
    assert.equal(await js('location.pathname'), '/assignments');

    await go('/map');
    await click('[data-stall-url]');
    await wait("document.querySelector('[data-record-actions][data-enhanced]')", 'enhanced map details');
    await auditActions('/map AJAX', true);

    await go('/contracts/create?tenant_id=1&assignment_id=1');
    await click('[data-generate-action] button');
    await wait("document.querySelector('[data-download-docx]')?.hasAttribute('href')", 'generated lease document');
    await auditActions('/contracts working copy', true);
    const generatedDocx = await js(`fetch(document.querySelector('[data-download-docx]').href).then(response=>[response.ok,response.headers.get('content-type')])`);
    assert.deepEqual(generatedDocx, [true, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    const retryPdf = '[data-retry-pdf]:not([hidden]) button';
    if (await js(read(retryPdf) + ' !== null')) {
        await click(retryPdf);
        await wait("document.querySelector('[data-retry-pdf]')?.getAttribute('aria-busy') === null", 'PDF retry response');
        assert(await js("document.querySelector('[data-retry-pdf] button > svg')"));
    }

    const assignment = "main article [data-record-actions]:has([aria-label='More actions'])";
    const more = assignment + " [aria-label='More actions']";
    const firstAction = assignment + " .record-action-icon:not([aria-expanded])";
    const overflow = assignment + " .record-action-overflow:not([hidden])";
    for (const width of [1500,768,390]) {
        await cdp('Emulation.setDeviceMetricsOverride', {width,height:width===1500?1000:840,deviceScaleFactor:1,mobile:false});
        await go('/manage/tenants/1?tab=assignments');
        await wait(read(more), 'assignment overflow trigger');
        assert.equal(await js(`${read(assignment)}.querySelectorAll(':scope > .record-action-icon:not([aria-expanded])').length`),3);
        await hover(firstAction,'View stall');
        const labels = await js(`[...${read(assignment)}.querySelectorAll('[data-action-icon]')].map(action=>action.dataset.actionTip)`);
        assert.equal(new Set(labels).size,8);
        assert.deepEqual(labels.slice(0,3), ['View stall','Record payment','Generate Lease Contract']);
        await js(`${read(firstAction)}.focus()`);
        await tab();
        await wait(`${read(tip)}?.textContent==='Record payment'`, 'keyboard tooltip');
        await escape();
        await wait(`!${read(tip)}`, 'keyboard dismiss');
        await click(more);
        await bounds(overflow);
        assert.deepEqual(await js(`[...${read(overflow)}.querySelectorAll('.record-action')].map(link=>link.innerText.trim())`), ['Billing history','Payment history','Manage rental rate','Transfer or renew','End stall assignment']);
        assert(await js(`${read(overflow)}.contains(document.activeElement)`));
        if (width === 390) {
            const shot = await cdp('Page.captureScreenshot', {format:'png'});
            await fs.writeFile(path.join(evidence,'mobile-overflow.png'), Buffer.from(shot.data,'base64'));
        }
        await escape();
        assert(await js(`document.activeElement===${read(more)} && !${read(overflow)}`));
        checks.viewports.push(width);
    }
    await cdp('Emulation.setDeviceMetricsOverride', {width:1500,height:900,deviceScaleFactor:1,mobile:false});
    await go('/manage/tenants/1?tab=assignments');
    await hover(more,'More actions',true);
    await capture('desktop-tooltip.png');
    await click(more);
    await bounds(overflow);
    const shown = await cdp('Page.captureScreenshot', {format:'png'});
    await fs.writeFile(path.join(evidence,'desktop-overflow.png'),Buffer.from(shown.data,'base64'));
    await cdp('Network.setBlockedURLs',{urls:['*/assets/record-actions.js']});
    await go('/manage/tenants/1?tab=assignments');
    assert(await js("[...document.querySelectorAll('[data-record-actions] a')].some(a=>a.innerText==='Payment history')"));
    const fallback = await cdp('Page.captureScreenshot',{format:'png'});
    await fs.writeFile(path.join(evidence,'text-fallback.png'),Buffer.from(fallback.data,'base64'));
    await cdp('Network.setBlockedURLs',{urls:[]});

    await cdp('Emulation.setDeviceMetricsOverride', {width:390,height:844,deviceScaleFactor:2,mobile:true});
    await cdp('Emulation.setTouchEmulationEnabled', {enabled:true,maxTouchPoints:5});
    await go('/manage/tenants/1?tab=assignments');
    assert(await js("navigator.maxTouchPoints > 0 && matchMedia('(pointer: coarse)').matches"));
    await js("document.addEventListener('pointerdown', event => {window.lastPointerType = event.pointerType;}, true)");
    async function tap(selector) {
        const center = await js(`(()=>{const node=${read(selector)};node.scrollIntoView({block:'nearest'});const r=node.getBoundingClientRect();return {x:r.left+r.width/2,y:r.top+r.height/2};})()`);
        await cdp('Input.dispatchTouchEvent', {type:'touchStart',touchPoints:[center]});
        await cdp('Input.dispatchTouchEvent', {type:'touchEnd',touchPoints:[]});
    }
    await tap(more);
    await wait(`${read(overflow)}?.getClientRects().length`, 'touch open');
    assert.equal(await js('window.lastPointerType'), 'touch');
    await bounds(overflow);
    await capture('touch-overflow.png');
    await tap('h1');
    await wait(`!${read(overflow)}`, 'outside touch dismiss');
    await tap(more);
    await tap(overflow + " a[href*='/billing']");
    await wait("location.pathname === '/billing' && new URLSearchParams(location.search).has('assignment_id')", 'overflow touch navigation');
    await cdp('Emulation.setTouchEmulationEnabled', {enabled:false});
    await cdp('Emulation.setDeviceMetricsOverride', {width:1500,height:900,deviceScaleFactor:1,mobile:false});
    checks.touch = ['touch pointer', 'open', 'outside dismiss', 'tap billing history'];

    await go('/manage/tenants/1?tab=assignments');
    await cdp('Accessibility.enable');
    async function accessibleActions() {
        const tree = await cdp('Accessibility.getFullAXTree');
        return tree.nodes.filter(node => !node.ignored);
    }
    const collapsed = await accessibleActions();
    const named = (nodes, role, name) => nodes.find(node => node.role?.value === role && node.name?.value === name);
    const expanded = node => node.properties.find(property => property.name === 'expanded')?.value.value;
    assert.equal(expanded(named(collapsed,'button','More actions')), false);
    assert(named(collapsed,'link','View stall'));
    assert(!named(collapsed,'link','Billing history'));
    await click(more);
    const opened = await accessibleActions();
    assert.equal(expanded(named(opened,'button','More actions')), true);
    assert.equal(named(opened,'link','Billing history').properties.find(property => property.name === 'focused')?.value.value,true);
    await escape();
    const closed = await accessibleActions();
    assert.equal(named(closed,'button','More actions').properties.find(property => property.name === 'focused')?.value.value,true);
    assert(!named(closed,'link','Billing history'));
    checks.accessibilityTree = ['link and button names', 'expanded state', 'hidden choices', 'focus on open and Escape'];

    await go('/manage/tenants/businesses?orphaned=1');
    const reconcile = 'summary[data-action-icon="link"]';
    await hover(reconcile,'Reconcile unlinked business');
    await click(reconcile);
    const reconcileForm = 'form[action$="/reconcile"]';
    const reconcileUrl = await js(`${read(reconcileForm)}.action`);
    await set(reconcileForm+' input[name=tenant_reference]', 'TRAIN-PAY-01');
    await set(reconcileForm+' textarea[name=reason]', 'Verified fictional orphan for action QA.');
    await click(reconcileForm+' button');
    await wait("document.querySelector('.swal2-cancel')?.getClientRects().length",'reconciliation confirmation');
    await click('.swal2-cancel');
    await wait("!document.querySelector('.swal2-popup')",'cancelled reconciliation');
    assert(await js(read(reconcile) + ' !== null'));
    await capture('legacy-reconcile.png');
    await click(reconcileForm+' button');
    await wait("document.querySelector('.swal2-confirm')?.getClientRects().length",'reconciliation confirm');
    await click('.swal2-confirm');
    await wait("location.pathname.endsWith('/tenants/1') && document.body.innerText.includes('Business linked to the selected tenant.')",'reconciliation saved');
    assert(await js("document.querySelector('main').innerText.includes('Fictional unlinked business')"));
    checks.reconciliation = ['orphan action', 'cancel', 'confirm', 'new tenant ownership'];

    await click('form[action$="/logout"] button');
    await wait("location.pathname === '/login'", 'sign out the administrator');
    await set('input[name=email]','viewer@example.test');
    await set('input[name=password]',password);
    await click('form button');
    await wait("location.pathname === '/dashboard'", 'restricted session');
    await go('/manage/tenants/businesses');
    assert.equal(await js(read(reconcile) + ' === null'), true);
    const unauthorized = await js(`fetch(${literal(reconcileUrl)}, {
        method:'POST',body:new URLSearchParams({_token:document.querySelector('input[name=_token]').value,
            tenant_reference:'TRAIN-PAY-01',reason:'Fictional denied reconciliation'}),
    }).then(response=>response.status)`);
    assert.equal(unauthorized,403);
    checks.reconciliation.push('permission denied without tenants.manage');
    await go('/manage/stalls?q=TRAIN-A02');
    assert.deepEqual(await js("[...document.querySelectorAll('tbody [data-action-icon]')].map(action => action.dataset.actionTip)"), ['View details']);
    await go('/map');
    await click('[data-stall-url]');
    await wait("document.querySelector('[data-record-actions][data-enhanced]')", 'restricted map details');
    assert.deepEqual(await js("[...document.querySelectorAll('[data-record-actions] [data-action-icon]')].map(action => action.dataset.actionTip)"), ['Full stall record','Tenant record']);
    checks.restricted = ['stall directory', 'map'];
    assert.deepEqual(errors, []);
    assert.deepEqual(responses.filter(r=>r.status>=400 && r.path !== '/favicon.ico'
        && !(r.status===403 && r.path===new URL(reconcileUrl).pathname)), []);
    console.log(JSON.stringify({browser:version.Browser, checks}, null, 2));
} finally {
    ws.close();
}
