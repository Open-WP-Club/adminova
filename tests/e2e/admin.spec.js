const { test, expect } = require('@playwright/test');

test.beforeEach(async ({ page }) => {
  await page.goto('/wp-login.php');
  await page.locator('#user_login').fill(process.env.WP_USER || 'admin');
  await page.locator('#user_pass').fill(process.env.WP_PASSWORD || 'password');
  await page.locator('#wp-submit').click();
  await expect(page.locator('#wpadminbar')).toBeVisible();
});

test('dashboard and quick search work in the admin', async ({ page }) => {
  await page.goto('/wp-admin/');
  await expect(page.locator('#adminova_overview')).toBeVisible();
  await expect(page.getByText('Sales today', { exact: true })).toBeVisible();
  await page.keyboard.press('ControlOrMeta+k');
  const palette = page.locator('#adminova-palette');
  await expect(palette).toBeVisible();
  await palette.locator('input').fill('products');
  await expect(palette.locator('li').filter({ hasText: /products/i }).first()).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(palette).toBeHidden();
});

test('theme preference persists after reload', async ({ page }) => {
  await page.goto('/wp-admin/');
  const body = page.locator('body');
  const wasDark = await body.evaluate(el => el.classList.contains('adminova-dark'));
  const saved = page.waitForResponse(response => response.url().includes('admin-ajax.php') && response.request().postData()?.includes('adminova_set_theme'));
  await page.locator('#wp-admin-bar-adminova-theme').click();
  expect((await saved).ok()).toBeTruthy();
  await page.reload();
  await expect(body).toHaveClass(wasDark ? /^(?!.*adminova-dark).*$/ : /adminova-dark/);
  const restored = page.waitForResponse(response => response.url().includes('admin-ajax.php') && response.request().postData()?.includes('adminova_set_theme'));
  await page.locator('#wp-admin-bar-adminova-theme').click();
  await restored;
});

test('feature settings persist and control the dashboard widget', async ({ page }) => {
  await page.goto('/wp-admin/options-general.php?page=adminova');
  const dashboard = page.locator('input[name="adminova_features[dashboard]"]');
  const initial = await dashboard.isChecked();
  try {
    await dashboard.uncheck();
    await page.getByRole('button', { name: 'Save Changes' }).click();
    await expect(dashboard).not.toBeChecked();
    await page.goto('/wp-admin/');
    await expect(page.locator('#adminova_overview')).toHaveCount(0);
  } finally {
    await page.goto('/wp-admin/options-general.php?page=adminova');
    await dashboard.setChecked(initial);
    await page.getByRole('button', { name: 'Save Changes' }).click();
    await expect(dashboard).toHaveJSProperty('checked', initial);
  }
});

test('dashboard and primary controls remain legible in both themes', async ({ page }) => {
  const contrast = async (foreground, background) => {
    return page.evaluate(([fg, bg]) => {
      const luminance = color => {
        const rgb = color.match(/\d+(?:\.\d+)?/g).slice(0, 3).map(Number);
        const channels = rgb.map(n => { n /= 255; return n <= 0.04045 ? n / 12.92 : ((n + 0.055) / 1.055) ** 2.4; });
        return channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722;
      };
      const a = luminance(fg), b = luminance(bg);
      return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    }, [foreground, background]);
  };
  for (const dark of [false, true]) {
    await page.goto('/wp-admin/');
    await page.locator('body').evaluate((body, enabled) => body.classList.toggle('adminova-dark', enabled), dark);
    const heading = page.locator('#adminova_overview h4').first();
    const panel = page.locator('#adminova_overview');
    expect(await contrast(await heading.evaluate(el => getComputedStyle(el).color), await panel.evaluate(el => getComputedStyle(el).backgroundColor))).toBeGreaterThanOrEqual(4.5);
    await page.goto('/wp-admin/options-general.php?page=adminova');
    await page.locator('body').evaluate((body, enabled) => body.classList.toggle('adminova-dark', enabled), dark);
    const button = page.locator('#submit');
    expect(await contrast(await button.evaluate(el => getComputedStyle(el).color), await button.evaluate(el => getComputedStyle(el).backgroundColor))).toBeGreaterThanOrEqual(4.5);
  }
});

test('theme reverts when saving fails', async ({ page }) => {
  await page.goto('/wp-admin/');
  const body = page.locator('body');
  const initial = await body.evaluate(el => el.classList.contains('adminova-dark'));
  await page.route('**/wp-admin/admin-ajax.php', route => route.fulfill({ status: 500, body: 'error' }));
  await page.locator('#wp-admin-bar-adminova-theme').click();
  await expect(body).toHaveClass(initial ? /adminova-dark/ : /^(?!.*adminova-dark).*$/);
  await expect(page.locator('#wp-admin-bar-adminova-theme')).not.toHaveAttribute('data-saving', '1');
});
