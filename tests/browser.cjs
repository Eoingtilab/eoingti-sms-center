const {chromium} = require(process.env.ESMS_QA_PLAYWRIGHT);
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const base=process.env.ESMS_QA_BASE;
const zip=process.env.ESMS_QA_ZIP;
const original=process.env.ESMS_QA_ORIGINAL;
const mode=process.env.ESMS_QA_MODE;
const evidence=process.env.ESMS_QA_EVIDENCE;
assert.match(base,/^http:\/\/127\.0\.0\.1:\d+$/,'QA accepts only its isolated loopback server');
fs.mkdirSync(evidence,{recursive:true});
const started=Date.now();
let count=0;
function saveSummary(status){fs.writeFileSync(path.join(evidence,'browser-summary.json'),JSON.stringify({schema:1,mode,status,assertions:count,elapsed_seconds:(Date.now()-started)/1000,package:path.basename(zip)},null,2)+'\n');}
function check(condition,name){assert.ok(condition,name);console.log('PASS '+name);count++}
const url=(suffix)=>base+suffix;
async function clickNav(page,locator){
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),locator.click()]);
}
const admin=(tab='',q='')=>url('/wp-admin/admin.php?page=eoingti-sms'+(tab?'-'+tab:'')+q);
async function login(page,user,pw){
  await page.goto(url('/wp-login.php'),{waitUntil:'domcontentloaded'});
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(pw);
  await clickNav(page,page.locator('#wp-submit'));
  await page.waitForURL(/\/wp-admin\//);
}
async function upload(page,file,overwrite=false){
  await page.goto(url('/wp-admin/plugin-install.php?tab=upload'),{waitUntil:'domcontentloaded'});
  await page.locator('input[name=pluginzip]').setInputFiles(file);
  await clickNav(page,page.locator('#install-plugin-submit'));
  if(overwrite){
    const replace=page.locator('a.update-from-upload-overwrite, a[href*="overwrite=update-plugin"]').first();
    await replace.waitFor({state:'visible'});await clickNav(page,replace);
  }
  await page.goto(url('/wp-admin/plugins.php'),{waitUntil:'domcontentloaded'});
  const row=page.locator('tr[data-plugin="eoingti-sms-center/eoingti-sms-center.php"]');
  await row.waitFor();
  if(!(await row.getAttribute('class')).includes('active') || (await row.getAttribute('class')).includes('inactive')){
    const link=row.locator('a[href*="action=activate"]').first();
    await clickNav(page,link);
  }
  await page.goto(url('/wp-admin/plugins.php'),{waitUntil:'domcontentloaded'});
  check((await row.getAttribute('class')).split(/\s+/).includes('active'),'ZIP installed and activated: '+path.basename(file));
}
const form=(page,op)=>page.locator('form').filter({has:page.locator('input[name=operation][value="'+op+'"]')});
async function settings(page,initial=false,enable=true){
  await page.goto(admin('settings'),{waitUntil:'domcontentloaded'});
  if(initial){await page.locator('input[name=app_key]').fill('fixture_app');await page.locator('input[name=secret_key]').fill('fixture_secret');}
  await page.locator('input[name=sms_cost]').fill('9.5');await page.locator('input[name=lms_cost]').fill('25');
  if(enable)await page.locator('input[name=enabled]').check();else await page.locator('input[name=enabled]').uncheck();
  await clickNav(page,page.getByRole('button',{name:'연결 확인 및 저장'}));
  check((await page.locator('.esms-status').textContent()).includes(initial||!enable?'꺼짐':'켜짐'),'settings '+(initial?'initial send disabled':enable?'enabled':'disabled'));
}
async function contact(page,n,blocked=false,edit=''){
  await page.goto(admin('contacts',edit),{waitUntil:'domcontentloaded'});
  const f=form(page,'contact');
  await f.locator('[name=name]').fill('테스트 '+n);
  await f.locator('[name=phone]').fill('0100000000'+n);
  await f.locator('[name=group_name]').fill('업무 테스트');
  if(blocked)await f.locator('[name=opted_out]').check();else await f.locator('[name=opted_out]').uncheck();
  await clickNav(page,f.getByRole('button',{name:'주소 저장'}));
  await page.locator('.esms-table').getByText('0100000000'+n,{exact:true}).waitFor();
  check(await page.locator('.esms-table').getByText('0100000000'+n,{exact:true}).count()===1,'contact '+n+' saved');
}
async function state(page){
  const result=await page.context().request.get(url('/wp-admin/admin-ajax.php?action=esms_qa_state'));
  assert.equal(result.status(),200);
  return result.json();
}
async function preview(page,phones,body,type='auto',title=''){
  await page.goto(admin(),{waitUntil:'domcontentloaded'});
  await page.locator('[name=mode]').selectOption('direct');
  await page.locator('[name=phones]').fill(phones);
  await page.locator('[name=type]').selectOption(type);
  await page.locator('[name=body]').fill(body);
  await page.locator('[name=title]').fill(title);
  await clickNav(page,page.getByRole('button',{name:'발송 미리보기'}));
  await page.locator('input[name=token]').first().waitFor({state:'attached'});
  check((await page.locator('.esms').innerText()).includes('발송 확인'),'send preview rendered');
}
async function capture(page,op){
  return form(page,op).evaluate(f=>Object.fromEntries(new FormData(f).entries()));
}
async function dispatch(page){
  const f=form(page,'dispatch');
  await f.locator('input[name=confirm]').check();
  const saved=await capture(page,'dispatch');
  await clickNav(page,f.getByRole('button',{name:'문자 보내기'}));
  check(page.url().includes('page=eoingti-sms-history')&&page.url().includes('job='),'dispatch history redirect');
  check((await page.locator('.esms').innerText()).includes('접수'),'mock request accepted');
  return saved;
}
async function refresh(page){
  await clickNav(page,form(page,'refresh').first().getByRole('button',{name:'결과 확인'}));
  check((await page.locator('.esms-table').innerText()).includes('전달 완료'),'mock result delivered');
}
async function replay(page,fields){
  const response=await page.context().request.post(url('/wp-admin/admin-post.php'),{form:fields,maxRedirects:0});
  check(response.status()>=400,'unsafe replay rejected');
}
async function screens(page,rc){
  for(const tab of ['', 'contacts','history','settings']){
    const response=await page.goto(admin(tab),{waitUntil:'domcontentloaded'});
    check(response.status()===200,'screen HTTP 200 '+(tab||'send'));
    check(await page.locator('.esms').count()===1,'screen body '+(tab||'send'));
    if(rc){
      check(await page.locator('.nalapps-global-nav').count()===1,'common nav '+(tab||'send'));
      check(await page.locator('.nalapps-nav [aria-current=page]').count()===1,'active nav '+(tab||'send'));
      check(await page.locator('body.nalapps-admin-screen').count()===1,'body scope '+(tab||'send'));
      check(await page.locator('#eoingti-sms-nalapps-ui-css').count()===1,'canonical style loaded '+(tab||'send'));
      const hostFont=await page.addStyleTag({content:"body.wp-admin {font-family:'Segoe UI','Open Sans',sans-serif!important;}"});
      const fonts=await page.evaluate(()=>{
        const family=selector=>getComputedStyle(document.querySelector(selector)).fontFamily;
        return {body:family('body.wp-admin'),header:family('.esms-header h1'),nav:family('.nalapps-nav [aria-current=page]'),
          panel:family('.esms .nalapps-panel-heading h2'),icon:family('.esms-header .dashicons')};
      });
      check([fonts.header,fonts.nav,fonts.panel].every(font=>/^[\"']?Pretendard/.test(font)),'product typography survives host body font '+(tab||'send'));
      check(fonts.body.includes('Segoe UI')&&!fonts.body.includes('Pretendard'),'host body font remains unchanged '+(tab||'send'));
      check(fonts.icon.toLowerCase().includes('dashicons'),'icon font remains dashicons '+(tab||'send'));
      await hostFont.evaluate(node=>node.remove());
      const sizes=await page.locator('.esms input[type=text], .esms input[type=tel], .esms input[type=search], .esms input[type=file]').evaluateAll(items=>items.filter(e=>e.getBoundingClientRect().height>0).map(e=>({name:e.name,height:e.getBoundingClientRect().height})));
      check(sizes.every(e=>e.height>=39),'consistent input geometry '+(tab||'send')+' '+JSON.stringify(sizes));
      await page.screenshot({path:path.join(evidence,(tab||'send')+'.png'),fullPage:true,animations:'disabled'});
    }
  }
  if(rc){
    await page.goto(url('/wp-admin/options-general.php'),{waitUntil:'domcontentloaded'});
    check(await page.locator('body.eoingti-sms-admin-screen').count()===0,'no global body leakage');
    check(await page.locator('#eoingti-sms-nalapps-ui-css').count()===0,'no global CSS leakage');
    await page.setViewportSize({width:390,height:844});
    for(const tab of ['', 'contacts','history','settings']){
      await page.goto(admin(tab),{waitUntil:'domcontentloaded'});
      const layout=await page.locator('.esms').evaluate(e=>({width:e.getBoundingClientRect().width,scroll:e.scrollWidth}));
      check(layout.scroll<=layout.width+3,'mobile content overflow '+(tab||'send')+' '+JSON.stringify(layout));
      const headerBounds=await page.evaluate(()=>{
        const brand=document.querySelector('.nalapps-brand').getBoundingClientRect();
        const bar=document.querySelector('#wpadminbar').getBoundingClientRect();
        return {brandTop:brand.top,barBottom:bar.bottom};
      });
      check(headerBounds.brandTop>=headerBounds.barBottom-1,'mobile header clear of toolbar '+(tab||'send')+' '+JSON.stringify(headerBounds));
      await page.screenshot({path:path.join(evidence,'mobile-'+(tab||'send')+'.png'),fullPage:true,animations:'disabled'});
    }
    await page.setViewportSize({width:1440,height:1000});
  }
}
(async()=>{
  const browser=await chromium.launch({headless:true,executablePath:process.env.ESMS_QA_CHROME});
  const context=await browser.newContext({viewport:{width:1440,height:1000},ignoreHTTPSErrors:false,reducedMotion:'reduce'});
  await context.route('**/*',route=>route.request().url().startsWith(base+'/')?route.continue():route.abort());
  const page=await context.newPage();
  page.setDefaultTimeout(15000);
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  try{
    await login(page,process.env.ESMS_QA_USER,process.env.ESMS_QA_PASSWORD);
    if(mode==='layout'){
      await upload(page,zip);
      await screens(page,true);
    }else if(mode==='upgrade'){
      await upload(page,original);
      await settings(page,true);await settings(page,false,true);
      await contact(page,1);await contact(page,2,true);
      await preview(page,'01000000001','업그레이드 이전 내용');
      await dispatch(page);await refresh(page);
      const before=await state(page);
      await upload(page,zip,true);
      await page.goto(admin('settings'));check((await page.locator('.esms-status').innerText()).includes('켜짐'),'v1.0.0 settings preserved');
      await page.goto(admin('contacts'));check((await page.locator('.esms-table').innerText()).includes('01000000002'),'v1.0.0 opted-out contact preserved');
      await page.goto(admin('history'));await clickNav(page,page.locator('.esms-table a[href*="job="]').first());
      check((await page.locator('.esms-message').innerText()).includes('업그레이드 이전 내용'),'v1.0.0 encrypted history readable');
      const after=await state(page);assert.deepEqual(after,before);check(true,'upgrade preserves DB rows and performs no sends');
      await screens(page,true);
    }else{
      await upload(page,zip);
      await page.goto(admin('settings'));
      check((await page.locator('.esms-status').innerText()).includes('꺼짐'),'fresh install send off');
      await settings(page,true);await settings(page,false,true);
      const staleSettings=await capture(page,'settings');
      const other=await context.newPage();
      await other.goto(admin('settings'),{waitUntil:'domcontentloaded'});
      await clickNav(other,other.getByRole('button',{name:'즉시 발송 끄기'}));
      await replay(page,staleSettings);
      await page.goto(admin('settings'),{waitUntil:'domcontentloaded'});
      check((await page.locator('.esms-status').innerText()).includes('꺼짐'),'stale settings form cannot undo emergency disable');
      await other.close();
      await settings(page,false,true);
      await contact(page,1);await contact(page,2,true);
      await page.goto(admin('contacts'));
      const cf=form(page,'import');
      await cf.locator('[name=recipient_file]').setInputFiles({name:'fixture.csv',mimeType:'text/csv',buffer:Buffer.from('\ufeff이름,휴대폰,그룹\r\n테스트 3,01000000003,업무 테스트\r\n중복,01000000001,업무 테스트\r\n')});
      await clickNav(page,cf.getByRole('button',{name:'가져오기 미리보기'}));
      await clickNav(page,form(page,'import_commit').getByRole('button',{name:'새 주소 저장'}));
      check((await state(page)).contacts===3,'CSV import preserves existing contact');
      await page.goto(admin('contacts'));
      await form(page,'import').locator('[name=recipient_file]').setInputFiles({name:'fixture.csv',mimeType:'text/csv',buffer:Buffer.from('이름,휴대폰,그룹\r\n테스트 4,01000000004,업무 테스트\r\n')});
      await clickNav(page,form(page,'import').getByRole('button',{name:'가져오기 미리보기'}));
      await clickNav(page,form(page,'cancel_preview').getByRole('button',{name:'가져오기 취소'}));
      check((await state(page)).contacts===3,'cancel import writes no contacts');
      await preview(page,'01000000001','미리보기 수정 전');
      await page.locator('#esms-compose [name=body]').fill('미리보기 수정 후');
      check(await page.locator('[data-confirm-preview] button').isDisabled(),'editing body disables old dispatch');
      check(await page.locator('[data-confirm-preview] [name=confirm]').isDisabled(),'editing body disables old confirmation');
      check(await page.locator('[data-preview-stale]').isVisible(),'changed preview notice visible');
      await clickNav(page,page.getByRole('button',{name:'발송 미리보기'}));
      check(await page.locator('[data-confirm-preview] button').isEnabled(),'fresh preview restores dispatch');
      check((await page.locator('.esms-card').filter({has:page.locator('[data-confirm-preview]')}).innerText()).includes('미리보기 수정 후'),'fresh preview contains edited body');
      await page.locator('#esms-compose [name=phones]').fill('01000000003');
      check(await page.locator('[data-confirm-preview] button').isDisabled(),'editing recipients disables old dispatch');
      await clickNav(page,form(page,'cancel_preview').getByRole('button',{name:'미리보기 취소'}));
      check((await state(page)).posts===0,'editing and cancelling preview never sends');
      await preview(page,'01000000001\n01000000002\n01000000001','업무 안내 테스트');
      check((await page.locator('.esms').innerText()).includes('중복 1명'),'duplicate count displayed');
      check((await page.locator('.esms').innerText()).includes('수신거부 1명 제외'),'optout count displayed');
      const previous=await dispatch(page);await refresh(page);
      await replay(page,previous);
      check((await state(page)).posts===1,'same preview cannot double send');
      await page.goto(admin('history'));await clickNav(page,page.locator('.esms-table a[href*="job="]').first());
      await clickNav(page,page.getByRole('link',{name:'내용만 다시 작성'}));
      check(await page.locator('[name=body]').inputValue()==='업무 안내 테스트','reuse body');
      check(await page.locator('[name=phones]').inputValue()==='','reuse never copies recipients');
      await preview(page,'01000000003','취소할 문자');
      const cancelled=await capture(page,'dispatch');cancelled.confirm='1';
      await clickNav(page,form(page,'cancel_preview').getByRole('button',{name:'미리보기 취소'}));
      await replay(page,cancelled);
      check((await state(page)).posts===1,'cancelled send cannot dispatch');
      await preview(page,'01000000003','가'.repeat(46),'auto','장문 안내');
      check((await page.locator('.esms').innerText()).includes('LMS · 1명'),'auto LMS preview');
      await dispatch(page);await refresh(page);
      check((await state(page)).posts===2,'mock SMS and LMS both dispatched exactly once');
      await page.goto(admin());
      await page.locator('[name=mode]').selectOption('group');
      await page.locator('[name=group]').selectOption('업무 테스트');
      await page.locator('[name=body]').fill('그룹 미리보기');
      await clickNav(page,page.getByRole('button',{name:'발송 미리보기'}));
      check((await page.locator('.esms').innerText()).includes('수신거부 1명 제외'),'group exclusion count');
      const pending=await capture(page,'dispatch');pending.confirm='1';
      await page.goto(admin('settings'));await clickNav(page,page.getByRole('button',{name:'즉시 발송 끄기'}));
      await replay(page,pending);
      check((await state(page)).posts===2,'emergency disable blocks existing preview');
      await settings(page,false,true);
      await preview(page,'01000000003','발송 전 수신거부 테스트');
      const pendingOpt=await capture(page,'dispatch');pendingOpt.confirm='1';
      await page.goto(admin('contacts'));
      const edit=await page.locator('tr').filter({hasText:'01000000003'}).getByRole('link',{name:'수정'}).getAttribute('href');
      await page.goto(edit);await form(page,'contact').locator('[name=opted_out]').check();await clickNav(page,form(page,'contact').getByRole('button',{name:'주소 저장'}));
      await replay(page,pendingOpt);
      check((await state(page)).posts===2,'late optout blocks dispatch');
      await page.goto(admin('contacts'));
      const blocked=await page.locator('tr').filter({hasText:'01000000002'}).getByRole('link',{name:'수정'}).getAttribute('href');
      await page.goto(blocked);await form(page,'contact').locator('[name=opted_out]').uncheck();
      const optin=await capture(page,'contact');
      await replay(page,optin);
      check((await state(page)).posts===2,'opt-in without explicit consent rejected');
      await screens(page,true);
      const low=await browser.newContext();await low.route('**/*',route=>route.request().url().startsWith(base+'/')?route.continue():route.abort());
      const lp=await low.newPage();await login(lp,process.env.ESMS_QA_SUBSCRIBER,process.env.ESMS_QA_SUB_PASSWORD);
      const denied=await lp.goto(admin());check(denied.status()===403,'subscriber admin screen denied');await low.close();
    }
    check(errors.length===0,'no browser page errors: '+errors.join('; '));
    saveSummary('passed');
    console.log('BROWSER_PASS '+mode+' '+count+' assertions');
  }catch(e){saveSummary('failed');await page.screenshot({path:path.join(evidence,'failure.png'),fullPage:true}).catch(()=>{});console.error('URL',page.url());console.error((await page.locator('body').innerText().catch(()=>'' )).slice(0,1800));throw e;}
  finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
