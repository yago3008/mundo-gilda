import fs from 'node:fs';
import path from 'node:path';
import { BASE_URL, MAILPIT_URL } from './helpers/env';

/** Estado inicial de todo navegador dos testes (playwright.config.ts → use.storageState). */
export const E2E_STATE = path.join(__dirname, '.state', 'e2e.json');

// Falha cedo, com mensagem clara, se o ambiente local não estiver de pé.
export default async function globalSetup() {
  for (const [name, url] of [['Loja', `${BASE_URL}/`], ['Mailpit', `${MAILPIT_URL}/api/v1/info`]]) {
    try {
      const res = await fetch(url, { redirect: 'manual' });
      if (res.status >= 500) throw new Error(`HTTP ${res.status}`);
    } catch (err) {
      throw new Error(`${name} não responde em ${url} (${(err as Error).message}). Rode ./scripts/setup.sh antes dos testes.`);
    }
  }
  // Cookie que libera o "Pagamento de teste" no checkout (mu-plugins/gilda-test-gateway.php): para quem visita
  // ele não aparece; os testes fecham pedidos por ele.
  fs.mkdirSync(path.dirname(E2E_STATE), { recursive: true });
  const domain = new URL(BASE_URL).hostname;
  fs.writeFileSync(
    E2E_STATE,
    JSON.stringify({
      cookies: [{ name: 'gilda_e2e', value: '1', domain, path: '/', expires: -1, httpOnly: false, secure: false, sameSite: 'Lax' }],
      origins: [],
    }),
  );
}
