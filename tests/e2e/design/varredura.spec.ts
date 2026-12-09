import fs from 'node:fs';
import path from 'node:path';
import { test, type Page } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';
import { loginAsOwner, refuseCookies } from '../helpers/painel';
import { PRODUCT_URL, addToCartButton, pickInStockVariation, selectVariation } from '../helpers/shop';

/**
 * Varredura de design no celular e no tablet: passa por todas as telas da loja, da Minha conta e do
 * Painel GILDA; em 4 tamanhos de tela, tira um print de página inteira de cada uma e aponta o que dá
 * para medir sozinho:
 * - algo passando da largura da tela (rolagem para o lado);
 * - letra menor que 12 px;
 * - alvo de toque menor que 40 × 40 px (botões, links soltos, campos);
 * - imagem quebrada e erro de JavaScript.
 * O olhar de design (alinhamento, espaçamento, contraste, texto cortado) fica com o agente
 * .claude/agents/design-mobile.md, que lê os prints e o relatório.
 *
 * Rodar: cd tests/e2e; npx playwright test -c playwright.design.config.ts
 *        DESIGN_ONLY="painel" → só as telas cujo nome tem "painel"; DESIGN_DEVICES="celular-390" → só esse tamanho.
 * Saída: tests/e2e/design-report/ (report.md, report.json e um print por tela e tamanho).
 */

const OUT = path.join(__dirname, '..', 'design-report');
const DEVICES = [
  { name: 'celular-360', width: 360, height: 760, mobile: true },
  { name: 'celular-390', width: 390, height: 844, mobile: true },
  { name: 'tablet-768', width: 768, height: 1024, mobile: true },
  { name: 'tablet-1024', width: 1024, height: 768, mobile: true },
].filter((d) => !process.env.DESIGN_DEVICES || process.env.DESIGN_DEVICES.split(',').includes(d.name));

type Area = 'loja' | 'conta' | 'painel';
interface Screen { name: string; area: Area; url: string; prepare?: (page: Page) => Promise<void> }

const ALL_SCREENS: Screen[] = [
  { area: 'loja', name: 'inicio', url: '/' },
  { area: 'loja', name: 'produtos', url: '/produtos/' },
  { area: 'loja', name: 'categoria-camisas', url: '/categoria/camisas/' },
  { area: 'loja', name: 'peca-camisa-grao', url: PRODUCT_URL },
  {
    area: 'loja', name: 'peca-guia-de-tamanhos', url: PRODUCT_URL,
    prepare: async (page) => { await page.getByRole('button', { name: /guia de tamanhos/i }).first().click().catch(() => {}); await page.waitForTimeout(500); },
  },
  { area: 'loja', name: 'peca-calca', url: '/product-page/calca/' },
  { area: 'loja', name: 'capitulos', url: '/capitulos/' },
  { area: 'loja', name: 'quem-cria', url: '/quem-cria/' },
  { area: 'loja', name: 'duvidas-frequentes', url: '/duvidas-frequentes/' },
  { area: 'loja', name: 'cuidados', url: '/cuidados-com-as-pecas/' },
  { area: 'loja', name: 'privacidade', url: '/politica-de-privacidade/' },
  { area: 'loja', name: 'rastrear-encomenda', url: '/rastrear-encomenda/' },
  { area: 'loja', name: 'busca', url: '/?s=camisa&post_type=product' },
  { area: 'loja', name: 'pagina-nao-encontrada', url: '/nao-existe-esta-pagina/' },
  { area: 'loja', name: 'carrinho-vazio', url: '/carrinho/' },
  {
    area: 'loja', name: 'carrinho-com-peca', url: PRODUCT_URL,
    prepare: async (page) => {
      await selectVariation(page, await pickInStockVariation(page));
      await addToCartButton(page).click();
      await page.waitForTimeout(1500);
      await page.goto('/carrinho/', { waitUntil: 'load' });
      await page.waitForTimeout(1500);
    },
  },
  { area: 'loja', name: 'checkout', url: '/finalizar-compra/', prepare: async (page) => { await page.waitForTimeout(2000); } },
  { area: 'loja', name: 'minha-conta-entrar', url: '/minha-conta/' },
  { area: 'conta', name: 'conta-detalhes', url: '/minha-conta/editar-conta/' },
  { area: 'conta', name: 'conta-pedidos', url: '/minha-conta/pedidos/' },
  { area: 'conta', name: 'conta-enderecos', url: '/minha-conta/enderecos/' },
  { area: 'conta', name: 'conta-senha', url: '/minha-conta/senha/' },
  { area: 'painel', name: 'painel-inicio', url: '/wp-admin/admin.php?page=gilda-painel' },
  { area: 'painel', name: 'painel-pedidos', url: '/wp-admin/admin.php?page=wc-orders' },
  { area: 'painel', name: 'painel-clientes', url: '/wp-admin/admin.php?page=wc-admin&path=/customers' },
  { area: 'painel', name: 'painel-pecas', url: '/wp-admin/edit.php?post_type=product' },
  { area: 'painel', name: 'painel-nova-peca', url: '/wp-admin/admin.php?page=gilda-peca' },
  { area: 'painel', name: 'painel-avise-me', url: '/wp-admin/admin.php?page=gilda-stock-alerts' },
  { area: 'painel', name: 'painel-capitulos', url: '/wp-admin/edit.php?post_type=gilda_capitulo' },
  { area: 'painel', name: 'painel-novo-capitulo', url: '/wp-admin/post-new.php?post_type=gilda_capitulo' },
  { area: 'painel', name: 'painel-categorias', url: '/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product' },
  { area: 'painel', name: 'painel-cores', url: '/wp-admin/edit-tags.php?taxonomy=pa_cor&post_type=product' },
  { area: 'painel', name: 'painel-tamanhos', url: '/wp-admin/edit-tags.php?taxonomy=pa_tamanho&post_type=product' },
  { area: 'painel', name: 'painel-cupons', url: '/wp-admin/edit.php?post_type=shop_coupon' },
  { area: 'painel', name: 'painel-dados-da-loja', url: '/wp-admin/admin.php?page=gilda-dados-da-loja' },
  { area: 'painel', name: 'painel-emails', url: '/wp-admin/admin.php?page=gilda-emails' },
  { area: 'painel', name: 'painel-paginas', url: '/wp-admin/edit.php?post_type=page' },
];
const SCREENS = ALL_SCREENS.filter((s) => !process.env.DESIGN_ONLY || s.name.includes(process.env.DESIGN_ONLY));

interface Finding { device: string; screen: string; url: string; screenshot: string; overflow: string[]; smallText: string[]; smallTargets: string[]; brokenImages: string[]; errors: string[] }
const findings: Finding[] = [];

test.describe.configure({ mode: 'serial' });
test.setTimeout(30 * 60_000);

const stamp = Date.now().toString(36);
const owner = { username: `dona-design-${stamp}`, password: strongPassword() };
const customer = { username: `cliente-design-${stamp}`, password: strongPassword(), email: uniqueEmail('design') };
const users: number[] = [];

test.beforeAll(async () => {
  fs.rmSync(OUT, { recursive: true, force: true });
  fs.mkdirSync(OUT, { recursive: true });
  const api = await AdminApi.login();
  try {
    users.push((await api.createUser({ ...owner, email: uniqueEmail('dona-design'), role: 'gilda_dona', firstName: 'Giulia' })).id);
    users.push((await api.createUser({ ...customer, role: 'customer', firstName: 'Cliente' })).id);
  } finally {
    await api.dispose();
  }
});

test.afterAll(async () => {
  // O relatório primeiro: se a limpeza falhar (site fora do ar), a varredura não se perde.
  fs.writeFileSync(path.join(OUT, 'report.json'), JSON.stringify(findings, null, 2));
  fs.writeFileSync(path.join(OUT, 'report.md'), markdown());
  const api = await AdminApi.login().catch(() => null);
  if (!api) {
    console.warn(`Não consegui apagar os usuários de teste (${owner.username}, ${customer.username}): apague à mão.`);
    return;
  }
  try {
    for (const id of users) await api.deleteUser(id).catch(() => {});
  } finally {
    await api.dispose();
  }
});

/** Medidas automáticas da tela aberta. */
async function measure(page: Page) {
  return page.evaluate(() => {
    const vw = document.documentElement.clientWidth;
    const visible = (el: Element) => {
      const r = el.getBoundingClientRect();
      const cs = getComputedStyle(el);
      return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none' && Number(cs.opacity) > 0.05;
    };
    const label = (el: Element) => {
      const h = el as HTMLElement;
      const cls = typeof h.className === 'string' && h.className.trim() ? '.' + h.className.trim().split(/\s+/).slice(0, 2).join('.') : '';
      const text = (h.innerText || h.getAttribute('aria-label') || h.getAttribute('placeholder') || '').trim().replace(/\s+/g, ' ').slice(0, 40);
      return `${el.tagName.toLowerCase()}${h.id ? '#' + h.id : ''}${cls}${text ? ` "${text}"` : ''}`;
    };
    const inScroller = (el: Element) => {
      for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
        const ox = getComputedStyle(p).overflowX;
        if (ox === 'auto' || ox === 'scroll' || ox === 'hidden' || ox === 'clip') return true;
      }
      return false;
    };
    const hidden = (el: Element) => !!el.closest('.screen-reader-text, [aria-hidden="true"], [hidden], .gilda-color__native');
    const all = Array.from(document.body.querySelectorAll('*'));
    const overflow = all
      .filter((el) => !hidden(el) && visible(el) && el.getBoundingClientRect().right > vw + 1 && !inScroller(el))
      .filter((el, _i, arr) => !arr.some((o) => o !== el && o.contains(el)))
      .slice(0, 8)
      .map((el) => `${label(el)} (até ${Math.round(el.getBoundingClientRect().right)} px; tela ${vw} px)`);
    const pageWide = document.documentElement.scrollWidth > vw + 1 ? [`a página tem ${document.documentElement.scrollWidth} px de largura (tela ${vw} px)`] : [];
    const smallText = all
      .filter((el) => !hidden(el) && visible(el) && Array.from(el.childNodes).some((n) => n.nodeType === 3 && n.textContent!.trim()))
      .filter((el) => parseFloat(getComputedStyle(el).fontSize) < 12)
      .slice(0, 8)
      .map((el) => `${label(el)} (${getComputedStyle(el).fontSize})`);
    const targets = Array.from(document.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea, [role="button"]'))
      .filter((el) => !hidden(el) && visible(el) && !el.closest('p, li p, .wp-block-post-content, td p'))
      .filter((el) => { const r = el.getBoundingClientRect(); return r.width < 40 || r.height < 40; })
      .filter((el) => { const r = el.getBoundingClientRect(); return !(r.width >= 120 && r.height >= 24); }) // links de texto largos contam como fáceis de tocar
      .slice(0, 10)
      .map((el) => { const r = el.getBoundingClientRect(); return `${label(el)} (${Math.round(r.width)}×${Math.round(r.height)})`; });
    const brokenImages = Array.from(document.images).filter((img) => img.complete && img.naturalWidth === 0 && visible(img)).slice(0, 5).map((img) => img.currentSrc || img.src);
    return { overflow: [...pageWide, ...overflow], smallText, smallTargets: targets, brokenImages };
  });
}

function markdown(): string {
  const lines = ['# Varredura de design: celular e tablet', '', `Gerado em ${new Date().toLocaleString('pt-BR')}. Prints em \`design-report/<tamanho>/<tela>.png\`.`, ''];
  const problems = findings.filter((f) => f.overflow.length || f.smallText.length || f.smallTargets.length || f.brokenImages.length || f.errors.length);
  lines.push(`Telas × tamanhos: ${findings.length}. Com algum aviso automático: ${problems.length}.`, '');
  for (const f of findings) {
    const parts: string[] = [];
    if (f.overflow.length) parts.push(`- **Passa da largura:** ${f.overflow.join('; ')}`);
    if (f.smallText.length) parts.push(`- **Letra pequena:** ${f.smallText.join('; ')}`);
    if (f.smallTargets.length) parts.push(`- **Alvo de toque pequeno:** ${f.smallTargets.join('; ')}`);
    if (f.brokenImages.length) parts.push(`- **Imagem quebrada:** ${f.brokenImages.join('; ')}`);
    if (f.errors.length) parts.push(`- **Erro de JavaScript:** ${f.errors.join('; ')}`);
    lines.push(`## ${f.screen} · ${f.device}`, `\`${f.url}\` · print: \`${f.screenshot}\``, ...(parts.length ? parts : ['- sem avisos automáticos']), '');
  }
  return lines.join('\n');
}

for (const device of DEVICES) {
  test(`varredura ${device.name}`, async ({ browser }) => {
    const contexts: Record<Area, Awaited<ReturnType<typeof browser.newContext>> | null> = { loja: null, conta: null, painel: null };
    const context = async (area: Area) => {
      if (contexts[area]) return contexts[area]!;
      const ctx = await browser.newContext({ viewport: { width: device.width, height: device.height }, isMobile: device.mobile, hasTouch: true, deviceScaleFactor: 2, locale: 'pt-BR' });
      const page = await ctx.newPage();
      if (area === 'painel') await loginAsOwner(page, owner);
      if (area === 'conta') {
        await page.goto('/minha-conta/');
        await refuseCookies(page);
        await page.locator('#username').fill(customer.username);
        await page.locator('#password').fill(customer.password);
        await page.locator('button[name="login"]').click();
        await page.locator('.woocommerce-MyAccount-navigation').waitFor(); // logada de verdade (a URL já casava antes do envio)
      }
      await page.close();
      contexts[area] = ctx;
      return ctx;
    };
    fs.mkdirSync(path.join(OUT, device.name), { recursive: true });
    for (const screen of SCREENS) {
      const page = await (await context(screen.area)).newPage();
      const errors: string[] = [];
      page.on('pageerror', (e) => errors.push(e.message.slice(0, 160)));
      try {
        await page.goto(screen.url, { waitUntil: 'load' });
        await refuseCookies(page);
        if (screen.prepare) await screen.prepare(page);
        // Rede parada e imagens decodificadas: sem isso, fotos ainda trocando de tamanho (srcset) saíam em branco.
        await page.waitForLoadState('networkidle', { timeout: 6_000 }).catch(() => {});
        await page.evaluate(() => Promise.race([
          Promise.all(Array.from(document.images).filter((i) => i.complete && i.naturalWidth > 0).map((i) => i.decode().catch(() => {}))),
          new Promise((done) => setTimeout(done, 3000)), // imagem preguiçosa fora da tela não termina nunca
        ])).catch(() => {});
        await page.waitForTimeout(700); // animações de entrada e fontes
        const shot = `${device.name}/${screen.name}.png`;
        await page.screenshot({ path: path.join(OUT, shot), fullPage: true, timeout: 60_000 }); // páginas longas e animadas (Capítulos)
        findings.push({ device: device.name, screen: screen.name, url: screen.url, screenshot: shot, ...(await measure(page)), errors });
      } catch (err) {
        findings.push({ device: device.name, screen: screen.name, url: screen.url, screenshot: '', overflow: [], smallText: [], smallTargets: [], brokenImages: [], errors: [...errors, `a tela não abriu: ${(err as Error).message.split('\n')[0]}`] });
      } finally {
        await page.close();
      }
    }
    for (const ctx of Object.values(contexts)) await ctx?.close();
    fs.writeFileSync(path.join(OUT, 'report.json'), JSON.stringify(findings, null, 2));
    fs.writeFileSync(path.join(OUT, 'report.md'), markdown());
  });
}
