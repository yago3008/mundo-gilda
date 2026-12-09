import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';
import { BASE_URL } from './helpers/env';

/**
 * Varredura de design no celular e no tablet (design/varredura.spec.ts). Fica fora da suíte normal:
 * cd tests/e2e; npx playwright test -c playwright.design.config.ts
 * Resultado em tests/e2e/design-report/ (report.md + prints). Usada pelo agente .claude/agents/design-mobile.md.
 */
export default defineConfig({
  testDir: './design',
  globalSetup: './global-setup.ts',
  workers: 1,
  fullyParallel: false,
  retries: 0,
  timeout: 30 * 60_000,
  expect: { timeout: 15_000 },
  reporter: [['list']],
  use: {
    baseURL: BASE_URL,
    storageState: path.join(__dirname, '.state', 'e2e.json'),
    locale: 'pt-BR',
    timezoneId: 'America/Sao_Paulo',
    actionTimeout: 15_000,
    navigationTimeout: 60_000,
  },
  projects: [{ name: 'design', use: { ...devices['Desktop Chrome'] } }],
});
