import { test, expect } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';
import { loginAsOwner, refuseCookies } from '../helpers/painel';
import type { Page } from '@playwright/test';

const titles = (page: Page) => page.locator('.gilda-pg-item__title').evaluateAll((els) => els.map((el) => (el as HTMLInputElement).value));

/**
 * Páginas de texto pela tela simples do painel (gilda-painel/paginas.php): a dona cria uma página de
 * perguntas e respostas, adiciona, muda a ordem, apaga e desfaz, publica e vê no site. As telas da loja
 * (carrinho) continuam no editor do WordPress.
 */

test.describe.configure({ mode: 'serial' });

const stamp = Date.now().toString(36);
const owner = { username: `dona-paginas-${stamp}`, password: strongPassword() };
let ownerId = 0;
let pageId = 0;

test.beforeAll(async () => {
  const api = await AdminApi.login();
  try {
    ownerId = (await api.createUser({ ...owner, email: uniqueEmail('dona-paginas'), role: 'gilda_dona', firstName: 'Giulia' })).id;
  } finally {
    await api.dispose();
  }
});

test.afterAll(async () => {
  const api = await AdminApi.login();
  try {
    if (pageId) await api['ctx'].fetch(`/wp-json/wp/v2/pages/${pageId}?force=true`, { method: 'DELETE', headers: { 'X-WP-Nonce': api['nonce'] } });
    if (ownerId) await api.deleteUser(ownerId);
  } finally {
    await api.dispose();
  }
});

test('perguntas e respostas: criar, ordenar, apagar com desfazer e publicar', async ({ page, browser }) => {
  await loginAsOwner(page, owner);

  await page.goto('/wp-admin/edit.php?post_type=page');
  await expect(page.locator('tr', { hasText: 'Dúvidas frequentes' }).locator('td.column-gilda_kind')).toHaveText(/Perguntas e respostas/i);
  await expect(page.locator('tr', { hasText: 'Carrinho' }).locator('a.row-title')).toHaveAttribute('href', /post\.php\?post=\d+&action=edit/);

  await page.goto('/wp-admin/post-new.php?post_type=page');
  await expect(page).toHaveURL(/page=gilda-pagina/);
  await page.getByRole('link', { name: /Perguntas e respostas/ }).click();

  const title = `Perguntas teste ${stamp}`;
  await page.locator('input[name="title"]').fill(title);
  const items = page.locator('[data-gilda-pg-item]');
  await items.nth(0).locator('.gilda-pg-item__title').fill('Primeira pergunta?');
  await items.nth(0).locator('textarea').fill('Resposta com **negrito** e [link](https://example.com).\n\n- item a\n- item b');
  await page.getByRole('button', { name: '+ Adicionar pergunta' }).click();
  await items.nth(1).locator('.gilda-pg-item__title').fill('Segunda pergunta?');
  await items.nth(1).locator('textarea').fill('Resposta dois.');
  await page.getByRole('button', { name: '+ Adicionar pergunta' }).click();
  await items.nth(2).locator('.gilda-pg-item__title').fill('Terceira pergunta?');
  await items.nth(2).locator('textarea').fill('Resposta três.');

  await items.nth(2).locator('[data-gilda-pg-move="up"]').click();
  await items.nth(0).locator('[data-gilda-pg-remove]').click();
  await expect(page.locator('[data-gilda-pg-undo]')).toContainText('Primeira pergunta?');
  await page.locator('[data-gilda-pg-undo-btn]').click();
  await expect.poll(() => titles(page)).toEqual(['Primeira pergunta?', 'Terceira pergunta?', 'Segunda pergunta?']);
  await items.nth(2).locator('[data-gilda-pg-remove]').click();

  await page.getByRole('button', { name: /Publicar página/ }).click();
  await expect(page).toHaveURL(/salvo=publish/);
  pageId = Number(new URL(page.url()).searchParams.get('pagina'));
  expect(pageId).toBeGreaterThan(0);
  await expect.poll(() => titles(page)).toEqual(['Primeira pergunta?', 'Terceira pergunta?']);

  const link = await page.locator('.gilda-notice--ok a').getAttribute('href');
  const visitor = await browser.newContext();
  const site = await visitor.newPage();
  await site.goto(link!);
  await refuseCookies(site);
  const main = site.locator('main');
  await expect(main).toContainText('Primeira pergunta?');
  await expect(main).toContainText('Terceira pergunta?');
  await expect(main).not.toContainText('Segunda pergunta?');
  await expect(main.locator('strong', { hasText: 'negrito' })).toHaveCount(1);
  await expect(main.locator('a[href="https://example.com"]')).toHaveCount(1);
  await expect(main.locator('li', { hasText: 'item b' })).toHaveCount(1);
  await visitor.close();
});
