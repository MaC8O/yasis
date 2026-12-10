// SSL Labs server test through its public web page, with the results hidden from its boards
// (hideResults=on, the "Do not show the results on the boards" box). Waits until the test is
// done, then saves the page text and a screenshot.
//   node --input-type=module - <host> <output folder> < ssllabs.mjs
import fs from 'fs';
import puppeteer from 'file:///D:/SDP/tools/lighthouse/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const [host, out] = process.argv.slice(2);
const url = `https://www.ssllabs.com/ssltest/analyze.html?d=${encodeURIComponent(host)}&hideResults=on&latest`;
const browser = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const page = await browser.newPage();
await page.setViewport({ width: 1200, height: 900 });
await page.goto(url, { waitUntil: 'networkidle2', timeout: 120000 });
const started = Date.now();
let text = '';
while (Date.now() - started < 20 * 60 * 1000) {
  text = await page.evaluate(() => document.body.innerText);
  if (/Overall Rating|Summary/.test(text) && !/Please wait|in progress/i.test(text)) break;
  await new Promise((r) => setTimeout(r, 20000));
  // The page refreshes itself while the test runs; reload if it hasn't.
  if (!/in progress|Please wait/i.test(text)) await page.reload({ waitUntil: 'networkidle2' });
}
// A host with several addresses shows a list: open the first one.
const link = await page.$('table.reportTable a[href*="analyze.html?d="]');
if (link && !/Overall Rating/.test(text)) {
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), link.click()]);
  text = await page.evaluate(() => document.body.innerText);
}
fs.writeFileSync(`${out}/ssllabs.txt`, text);
await page.screenshot({ path: `${out}/ssllabs.png`, fullPage: true });
const grade = (text.match(/Overall Rating\s*\n?\s*([A-F][+-]?|T|M)/) || [])[1] || '?';
console.log(`grade ${grade}; ${text.length} characters saved; url had hideResults=on`);
await browser.close();
