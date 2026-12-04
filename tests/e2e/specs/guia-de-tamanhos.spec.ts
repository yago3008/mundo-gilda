import fs from 'node:fs';
import path from 'node:path';
import { test, expect, type Page } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';
import { createPiece, loginAsOwner } from '../helpers/painel';

// Guia de tamanhos: tabela (não foto) na página da peça, alimentada pelas medidas que a dona põe na tela da peça.
test.describe.configure({ mode: 'serial' });

const SLUG = 'bermuda-envolto';
const IMAGES = path.resolve(__dirname, '..', '..', '..', 'data', 'images');
const stamp = Date.now().toString(36);
const owner = { username: `dona-guia-${stamp}`, password: strongPassword() };
const pieceName = `Camisa Guia ${stamp}`;

let api: AdminApi;
const created: { userId?: number; productId?: number; media: number[] } = { media: [] };
let originalM = '';

/** Campo de uma medida de um tamanho na tabela "Guia de tamanhos" da tela da peça. */
const measure = (page: Page, size: string, key: 'busto' | 'cintura' | 'quadril') =>
  page.locator('[data-gilda-guide] tbody tr', { has: page.getByRole('rowheader', { name: size, exact: true }) }).locator(`input[name$="[${key}]"]`);

test.beforeAll(async () => {
  api = await AdminApi.login();
  created.userId = (await api.createUser({ ...owner, email: uniqueEmail('dona-guia'), role: 'gilda_dona', firstName: 'Giulia' })).id;
  const file = fs.readdirSync(IMAGES).find((f) => /\.(webp|jpe?g|png)$/i.test(f))!;
  created.media.push((await api.uploadImage(path.join(IMAGES, file))).id);
});

test.afterAll(async ({ browser }) => {
  // As medidas ficam no tamanho (valem para todas as peças): devolve a do M como estava.
  if (originalM && created.productId) {
    const page = await browser.newPage();
    await loginAsOwner(page, owner);
    await page.goto(`/wp-admin/admin.php?page=gilda-peca&product=${created.productId}`);
    await measure(page, 'M', 'busto').fill(originalM);
    await page.locator('#gilda-peca-publish').click();
    await expect(page.locator('.gilda-notice--ok')).toBeVisible();
    await page.close();
  }
  if (created.productId) await api.deleteProduct(created.productId).catch(() => undefined);
  for (const id of created.media) await api.deleteMedia(id).catch(() => undefined);
  if (created.userId) await api.deleteUser(created.userId).catch(() => undefined);
  await api.dispose();
});

test('página da peça: botão "Guia de tamanhos" abre a tabela com os tamanhos da peça', async ({ page }) => {
  await page.goto(`/product-page/${SLUG}/`);
  const open = page.getByRole('button', { name: 'Guia de tamanhos' });
  await expect(open).toBeVisible();
  // fica ao lado de "Tamanho"
  await expect(page.locator('table.variations th.gilda-has-guide')).toContainText('Tamanho');

  await page.locator('.gilda-sizes label', { hasText: '40' }).click();
  await open.click();
  const dialog = page.getByRole('dialog', { name: /guia de tamanhos/i });
  await expect(dialog).toBeVisible();
  await expect(dialog.getByRole('columnheader')).toHaveText(['Tamanho', 'Busto', 'Cintura', 'Quadril']);
  await expect(dialog.locator('tbody th')).toHaveText(['36', '38', '40', '42', '44']);
  // as medidas da foto antiga viraram texto (36 = PP: 88 / 70 / 96)
  await expect(dialog.locator('tbody tr[data-size="36"] td')).toHaveText(['88', '70', '96']);
  // o tamanho escolhido vem marcado
  await expect(dialog.locator('tr.is-current th')).toHaveText('40');

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(open).toBeFocused();
});

test('peça sem tamanho (lenço) não mostra o botão', async ({ page }) => {
  const scarf = await api.productBySlug('lenco-manaca');
  await page.goto(`/?p=${scarf.id}`);
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Guia de tamanhos' })).toHaveCount(0);
});

test('peça nova: os tamanhos marcados entram sozinhos no guia, com a medida que a dona puser', async ({ page }) => {
  await loginAsOwner(page, owner);
  let changed = '';
  created.productId = await createPiece(page, {
    name: pieceName,
    price: '259,00',
    category: 'Camisas',
    photos: created.media,
    colors: ['Preto'],
    sizes: ['P', 'M'],
    stock: { 'Preto P': 1, 'Preto M': 1 },
    beforePublish: async () => {
      // só os tamanhos marcados aparecem na tabela; desmarcar esconde a linha
      const guide = page.locator('[data-gilda-guide]');
      await expect(guide).toBeVisible();
      await expect(guide.locator('tbody tr:not([hidden]) th')).toHaveText(['P', 'M']);
      originalM = await measure(page, 'M', 'busto').inputValue();
      changed = originalM === '97' ? '98' : '97';
      await measure(page, 'M', 'busto').fill(changed);
    },
  });

  const permalink = (await api.product(created.productId)).permalink;
  await page.goto(permalink);
  await page.getByRole('button', { name: 'Guia de tamanhos' }).click();
  const dialog = page.getByRole('dialog', { name: /guia de tamanhos/i });
  await expect(dialog.locator('tbody th')).toHaveText(['P', 'M']);
  await expect(dialog.locator('tbody tr[data-size="m"] td').first()).toHaveText(changed);
});

test('a tabela some na tela da peça sem tamanho e volta ao marcar', async ({ page }) => {
  await loginAsOwner(page, owner);
  await page.goto('/wp-admin/admin.php?page=gilda-peca');
  const guide = page.locator('[data-gilda-guide]');
  await expect(guide).toBeHidden();
  await page.locator('[data-gilda-sizes] label', { hasText: /^G$/ }).click();
  await expect(guide).toBeVisible();
  await expect(guide.locator('tbody tr:not([hidden]) th')).toHaveText(['G']);
  await page.locator('[data-gilda-sizes] label', { hasText: /^G$/ }).click();
  await expect(guide).toBeHidden();
});
