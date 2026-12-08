import { test, expect, type Page } from '@playwright/test';
import { AdminApi } from '../helpers/admin';
import { strongPassword, uniqueEmail } from '../helpers/env';
import { loginAsOwner } from '../helpers/painel';

/**
 * Painel da dona mais claro (docs/painel-gilda.md): letra grande, dicas no alto das telas do WooCommerce,
 * ações sempre visíveis e as janelas da GILDA; no lugar de alert/confirm/prompt do navegador
 * (gilda-painel/assets/owner.js). Nenhum popup nativo pode aparecer.
 */

const stamp = Date.now().toString(36);
const owner = { username: `dona-avisos-${stamp}`, password: strongPassword() };
const created = { userId: 0 };

test.describe.configure({ mode: 'serial' });

test.beforeAll(async () => {
  const api = await AdminApi.login();
  try {
    created.userId = (await api.createUser({ ...owner, email: uniqueEmail('dona'), role: 'gilda_dona', firstName: 'Gilda' })).id;
  } finally {
    await api.dispose();
  }
});

test.afterAll(async () => {
  const api = await AdminApi.login();
  try {
    if (created.userId) await api.deleteUser(created.userId);
  } finally {
    await api.dispose();
  }
});

/** Falha o teste se o navegador abrir um alert/confirm/prompt de verdade. */
function forbidNativeDialogs(page: Page): string[] {
  const seen: string[] = [];
  page.on('dialog', async (dialog) => {
    seen.push(`${dialog.type()}: ${dialog.message()}`);
    await dialog.dismiss();
  });
  return seen;
}

test('letra grande, dicas e ações à mostra nas telas do WooCommerce', async ({ page }) => {
  await loginAsOwner(page, owner);
  // Corpo e menu com letra de leitura (o WordPress usa 13 px).
  await expect(page.locator('.gilda-kpi__note').first()).toHaveCSS('font-size', '16px');
  await expect(page.locator('#adminmenu a.menu-top').first()).toHaveCSS('font-size', '15px');

  await page.goto('/wp-admin/edit.php?post_type=product');
  await expect(page.locator('h1.wp-heading-inline')).toContainText('Peças');
  await expect(page.locator('.page-title-action').first()).toHaveText('+ Nova peça');
  await expect(page.locator('.page-title-action', { hasText: 'Importar' })).toBeHidden();
  // A explicação da tela fica no "?" ao lado do título (owner.js, helpTips).
  await expect(page.locator('[data-gilda-tip="products"]')).toBeHidden();
  const help = page.locator('h1 .gilda-qm');
  await help.click();
  await expect(help).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('.gilda-qm__pop:visible')).toContainText('+ Nova peça');
  await page.keyboard.press('Escape');
  await expect(page.locator('.gilda-qm__pop:visible')).toHaveCount(0);
  await expect(page.locator('#adminmenu .wp-submenu a', { hasText: 'Avise-me' })).toBeVisible();
  const firstRow = page.locator('.wp-list-table tbody tr').first();
  await expect(firstRow.locator('.row-actions .edit a')).toBeVisible(); // sem passar o mouse
  await expect(firstRow.locator('td.column-price')).toHaveCSS('font-size', '16px');

  // Categorias: passar o mouse no "?" do Slug mostra a explicação simples, com exemplo.
  await page.goto('/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product');
  await page.getByRole('button', { name: 'Ajuda: Slug' }).hover();
  await expect(page.locator('.gilda-qm__pop:visible')).toContainText('camisas-sociais');
  await page.mouse.move(0, 0);
  await expect(page.locator('.gilda-qm__pop:visible')).toHaveCount(0);

  await page.goto('/wp-admin/edit.php?post_type=shop_coupon');
  await expect(page.locator('.gilda-title-action', { hasText: 'promoção em destaque' })).toHaveAttribute('href', /page=gilda-promocao/);

  await page.goto('/wp-admin/edit.php?post_type=shop_order');
  await page.locator('h1 .gilda-qm').click();
  await expect(page.locator('.gilda-qm__pop:visible')).toContainText('Processando');
  // Sem nenhum pedido (ex.: no CI, depois da limpeza dos outros testes) o WooCommerce mostra a tela
  // "ainda não há pedidos", sem tabela: as colunas só são conferidas quando a lista existe.
  if (await page.locator('.wp-list-table').count()) {
    await expect(page.locator('.wp-list-table thead th#origin')).toBeHidden();
    await expect(page.locator('.wp-list-table thead th#shipping_address')).toBeVisible();
  }
});

test('confirmação da GILDA;: cancelar não faz nada, confirmar segue com a ação, sem popup do navegador', async ({ page }) => {
  const native = forbidNativeDialogs(page);
  await loginAsOwner(page, owner);
  await page.goto('/wp-admin/admin.php?page=gilda-emails&email=customer_processing_order');
  const reset = page.getByRole('link', { name: 'Voltar aos textos padrão' });

  await reset.click();
  const dialog = page.getByRole('alertdialog', { name: 'Voltar aos textos padrão?' });
  await expect(dialog).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Cancelar' })).toBeFocused(); // ação perigosa: começa no Cancelar
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(/page=gilda-emails&email=customer_processing_order/);

  await reset.click();
  await dialog.getByRole('button', { name: 'Cancelar' }).click();
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(/page=gilda-emails&email=customer_processing_order/);

  // alert(), confirm() e prompt() chamados por scripts do WordPress/WooCommerce também viram janelas da GILDA;.
  const result = await page.evaluate(async () => {
    const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));
    const out: Record<string, unknown> = {};
    const link = document.createElement('a');
    link.href = '#apagado';
    link.textContent = 'apagar';
    link.setAttribute('onclick', "return confirm('Excluir esta observação?')");
    document.body.append(link);
    link.click();
    await wait(50);
    out.hashBefore = location.hash;
    (document.querySelector('.gilda-dialog__btn--ok') as HTMLButtonElement).click();
    await wait(50);
    out.hashAfter = location.hash;

    const button = document.createElement('button');
    button.type = 'button';
    button.addEventListener('click', () => { out.prompt = window.prompt('Nome da cor', 'Terracota'); });
    document.body.append(button);
    button.click();
    await wait(50);
    const input = document.querySelector('.gilda-dialog__input') as HTMLInputElement;
    input.value = 'Ferrugem';
    (document.querySelector('.gilda-dialog__btn--ok') as HTMLButtonElement).click();
    await wait(50);

    window.alert('Não foi possível salvar.');
    await wait(50);
    out.alertTitle = document.querySelector('.gilda-dialog__title')?.textContent;
    (document.querySelector('.gilda-dialog__btn--ok') as HTMLButtonElement).click();
    await wait(50);
    out.left = document.querySelectorAll('dialog.gilda-dialog').length;
    link.remove();
    button.remove();
    return out;
  });
  expect(result).toEqual({ hashBefore: '', hashAfter: '#apagado', prompt: 'Ferrugem', alertTitle: 'Algo deu errado', left: 0 });
  expect(native).toEqual([]);
});

test('caixa de seleção da GILDA; e "?" nos campos da tela Nova peça', async ({ page }) => {
  const native = forbidNativeDialogs(page);
  await loginAsOwner(page, owner);
  await page.goto('/wp-admin/admin.php?page=gilda-peca');
  // Categoria: botão + lista da GILDA; (o <select> continua no formulário, escondido).
  const box = page.locator('.gilda-select', { has: page.locator('#gilda-peca-category') });
  const button = box.locator('.gilda-select__button');
  await expect(button).toBeVisible();
  await button.click();
  const list = box.getByRole('listbox');
  await expect(list).toBeVisible();
  await list.getByRole('option', { name: 'Camisas' }).click();
  await expect(list).toBeHidden();
  await expect(page.locator('#gilda-peca-category option:checked')).toHaveText('Camisas');
  await expect(button).toContainText('Camisas');
  // Teclado: abre com seta, escolhe com Enter.
  await button.focus();
  await page.keyboard.press('ArrowDown');
  await expect(list).toBeVisible();
  await page.keyboard.press('ArrowDown');
  await page.keyboard.press('Enter');
  await expect(page.locator('#gilda-peca-category option:checked')).not.toHaveText('Camisas');

  // Dica do SKU: no "?" do rótulo, e o campo continua descrito por ela.
  const sku = page.getByRole('button', { name: 'Ajuda: Código da peça (SKU)' });
  await sku.click();
  await expect(page.locator('.gilda-qm__pop:visible')).toContainText('Gerado sozinho');
  await page.keyboard.press('Escape');
  await expect(sku).toBeFocused();
  expect(native).toEqual([]);
});
