// Usage: node ocr.js <base url> <screenshot dir> <folder with documents>
// Needs a test site with the plugin for text recognition, and admin with password Testpass12345!.
const { chromium } = require('playwright');
const [base, shots, docs] = process.argv.slice(2);
let failed = 0;
const ok = (name, cond, extra = '') => { if (!cond) failed++; console.log(`${cond ? 'ok  ' : 'FAIL'} ${name} ${cond ? '' : extra}`); };
(async () => {
  const browser = await chromium.launch();
  const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 })).newPage();
  const elsewhere = [];
  const sent = [];
  page.setDefaultTimeout(60000);
  page.context().on('request', request => {
    if (!/^(data|blob):/.test(request.url()) && !request.url().startsWith(base)) elsewhere.push(request.url());
    if (request.method() === 'POST') sent.push(request.postDataBuffer()?.toString('latin1') || '');
  });
  await page.goto(base + '/administrator/');
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', 'Testpass12345!');
  await page.click('#btn-login-submit');
  await page.waitForSelector('#sidebarmenu');
  elsewhere.length = 0;

  const message = async () => (await page.locator('joomla-alert').allInnerTexts()).join(' | ');
  const convert = async file => {
    await page.goto(base + '/administrator/index.php?option=com_documenttoarticle&view=import');
    await page.setInputFiles('#jform_document', docs + '/' + file);
    await page.selectOption('#jform_catid', '2');
    sent.length = 0;
    await page.click('main button[type=submit]');
    const states = new Set();
    const watch = setInterval(async () => states.add(await page.locator('main [role=status]').innerText({ timeout: 200 }).catch(() => '')), 150);
    await Promise.race([page.waitForURL(/layout=edit|view=repair/), page.waitForSelector('joomla-alert[type=danger], joomla-alert[type=error]')]);
    clearInterval(watch);
    return [...states].join(' | ');
  };
  const text = () => page.evaluate(() => document.querySelector('#jform_articletext').value);

  const states = await convert('pdf/nl-scan.pdf');
  ok('scan opens the article', page.url().includes('layout=edit') && /^Notulen ledenvergadering/.test(await page.inputValue('#jform_title')), await message());
  ok('tells what it is doing', /Recognising|herkennen/.test(states), states);
  const html = await text();
  ok('scan content', ['<h2>Begroting</h2>', 'penningmeester vraagt iedereen', '<li>Jan regelt een container', '<li>Sleutels haal je op', 'donderdag 8 oktober'].every(part => html.includes(part)), html);
  ok('told to read it again', /recognised in a scan: 1|herkend uit een scan: 1/.test(await message()), await message());
  ok('the scan itself is not sent', sent.length > 0 && !sent.some(one => one.includes('%PDF-')));
  await page.waitForTimeout(1500);
  await page.screenshot({ path: shots + '/ocr.png' });

  await convert('pdf/mixed-scan.pdf');
  ok('photos stay photos', ((await text()).match(/src="images\/documents\//g) || []).length === 2 && (await text()).includes('<li>Touwtrekken</li>'), await text());

  await convert('pdf/tabel-scan.pdf');
  ok('tables without lines', ((await text()).match(/<table/g) || []).length === 2 && (await text()).includes('<td>Den Helder</td>') && (await text()).includes('starten we om negen uur.</p>'), await text());

  await page.goto(base + '/administrator/index.php?option=com_documenttoarticle&view=import');
  await page.setInputFiles('#jform_document', ['nl-scan', 'empty-scan', 'tabel-scan'].map(name => docs + '/pdf/' + name + '.pdf'));
  await page.selectOption('#jform_catid', '2');
  await page.click('main button[type=submit]');
  await page.waitForSelector('#document-stop', { state: 'visible' });
  await page.waitForSelector('#document-stop', { state: 'hidden', timeout: 90000 });
  const rows = await page.locator('#document-list li').allInnerTexts();
  ok('several scans', await page.locator('#document-list .list-group-item-success').count() === 2 && /No text was found|geen tekst gevonden/.test(rows[0]) && /Notulen/.test(rows[1]), rows.join(' | '));

  await convert('pdf/empty-scan.pdf');
  ok('nothing to recognise', /No text was found|geen tekst gevonden/.test(await message()), await message());
  ok('nothing from elsewhere', elsewhere.length === 0, elsewhere.join());

  // Without the languages it cannot start, and has to say so.
  await page.context().route('**/languages/*', route => route.abort());
  await convert('pdf/nl-scan.pdf');
  ok('failure is told', page.url().includes('com_documenttoarticle') && /Update your browser|Werk je browser bij/.test(await message()), await message());
  console.log('     ' + await message());
  ok('can choose another file', await page.isEnabled('main button[type=submit]'));
  console.log(failed ? `${failed} failed` : 'all passed');
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
