import puppeteer from 'puppeteer';
const [S, paginas, salida] = process.argv.slice(2);
const b = await puppeteer.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true, args: ['--allow-file-access-from-files'], defaultViewport: { width: 1640, height: 800 } });
const p = await b.newPage();
await p.goto('file:///' + S + '/pdfjs/ver.html?p=' + paginas);
await p.waitForFunction('window.listo === true', { timeout: 60000 });
await p.screenshot({ path: salida, fullPage: true });
await b.close();
