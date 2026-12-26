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

test('dashboard stays usable on a phone-sized screen', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/wp-admin/');
  await expect(page.locator('#adminova_overview')).toBeVisible();
  await expect(page.locator('#adminova_overview .adminova-tile').first()).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBeTruthy();
});

test('settings are grouped and controls have meaningful labels on mobile', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/wp-admin/options-general.php?page=adminova');
  for (const name of ['Appearance and navigation', 'Dashboard and store overview', 'Orders and customers', 'Notifications']) {
    await expect(page.getByRole('heading', { name })).toBeVisible();
  }
  await expect(page.getByRole('checkbox', { name: 'Dashboard overview' })).toBeVisible();
  await expect(page.getByLabel('New-order email to')).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBeTruthy();
});

test('WordPress welcome panel follows both themes without losing its actions', async ({ page }) => {
  await page.goto('/wp-admin/');
  const panel = page.locator('#welcome-panel');
  await panel.evaluate(el => { el.style.display = 'block'; });
  for (const dark of [false, true]) {
    await page.locator('body').evaluate((body, enabled) => body.classList.toggle('adminova-dark', enabled), dark);
    await expect(panel.getByRole('heading', { name: 'Welcome to WordPress!' })).toBeVisible();
    await expect(panel.locator('.welcome-panel-column a').first()).toBeVisible();
    const heading = panel.locator('.welcome-panel-column h3').first();
    expect(await heading.evaluate(el => getComputedStyle(el).color)).toBe(dark ? 'rgb(229, 231, 235)' : 'rgb(29, 35, 39)');
  }
});

test('WooCommerce settings and select controls are readable in dark mode', async ({ page }) => {
  await page.goto('/wp-admin/admin.php?page=wc-settings');
  await page.locator('body').evaluate(el => el.classList.add('adminova-dark'));
  const heading = page.getByRole('heading', { name: 'Store Address' });
  await expect(heading).toBeVisible();
  expect(await heading.evaluate(el => getComputedStyle(el).color)).toBe('rgb(229, 231, 235)');
  const select = page.locator('.select2-selection').first();
  await expect(select).toBeVisible();
  expect(await select.evaluate(el => getComputedStyle(el).backgroundColor)).toBe('rgb(26, 29, 39)');
  await select.click();
  await expect(page.locator('.select2-dropdown')).toBeVisible();
  expect(await page.locator('.select2-dropdown').evaluate(el => getComputedStyle(el).backgroundColor)).toBe('rgb(26, 29, 39)');
});

test('WooCommerce payment, shipping, integration and coupon surfaces follow dark mode', async ({ page }) => {
  const darkBackground = 'rgb(15, 17, 23)';
  const darkSurface = 'rgb(26, 29, 39)';
  for (const tab of ['checkout', 'shipping', 'integration', 'email']) {
    await page.goto(`/wp-admin/admin.php?page=wc-settings&tab=${tab}`);
    await page.locator('body').evaluate(el => el.classList.add('adminova-dark'));
    await expect(page.locator('#wpcontent')).toHaveCSS('background-color', darkBackground);
    if (tab === 'checkout') {
      await expect(page.locator('.settings-payment-gateways .woocommerce-list__item').first()).toHaveCSS('background-color', darkSurface);
      await expect(page.locator('.settings-payment-gateways__header-title')).toHaveCSS('color', 'rgb(229, 231, 235)');
    }
    if (tab === 'shipping') {
      await expect(page.locator('.wc-shipping-zones')).toHaveCSS('background-color', darkSurface);
      await expect(page.locator('.wc-shipping-zones-blank-state p').first()).toHaveCSS('text-shadow', 'none');
    }
    if (tab === 'email') await expect(page.locator('.wc_emails').first()).toHaveCSS('background-color', darkSurface);
  }
  await page.goto('/wp-admin/edit.php?post_type=shop_coupon&legacy_coupon_menu=1');
  await page.locator('body').evaluate(el => el.classList.add('adminova-dark'));
  await expect(page.locator('.wp-list-table')).toHaveCSS('background-color', darkSurface);
});

test('core admin lists and theme cards follow the dark theme', async ({ page }) => {
  const surface = 'rgb(26, 29, 39)';
  await page.goto('/wp-admin/upload.php?mode=list');
  await page.locator('body').evaluate(el => el.classList.add('adminova-dark'));
  await expect(page.locator('.wp-filter')).toHaveCSS('background-color', surface);
  await page.goto('/wp-admin/plugins.php');
  await page.locator('body').evaluate(el => el.classList.add('adminova-dark'));
  await expect(page.locator('.plugins tr.inactive td').first()).toHaveCSS('background-color', surface);
  await expect(page.locator('.plugins tr.active .plugin-title strong').first()).toHaveCSS('color', 'rgb(229, 231, 235)');
  await page.goto('/wp-admin/themes.php');
  await page.locator('body').evaluate(el => el.classList.add('adminova-dark'));
  await expect(page.locator('.theme:not(.active) .theme-name').first()).toHaveCSS('background-color', surface);
});

test('AI tools, Blueprint and analytics share readable dark surfaces', async ({ page }) => {
  const surface = 'rgb(26, 29, 39)';
  const foreground = 'rgb(229, 231, 235)';
  const setDark = () => page.locator('body').evaluate(el => el.classList.add('adminova-dark'));
  await page.goto('/wp-admin/admin.php?page=wc-settings&tab=ai-tools');
  await setDark();
  await expect(page.locator('.wc-sales-readiness-card').first()).toHaveCSS('background-color', surface);
  await expect(page.locator('#wpbody')).toHaveCSS('background-color', 'rgb(15, 17, 23)');
  await page.goto('/wp-admin/admin.php?page=wc-settings&tab=ai-tools&section=shopping');
  await setDark();
  await expect(page.locator('.wc-sales-readiness input[readonly]')).toHaveCSS('background-color', 'rgb(15, 17, 23)');
  await page.goto('/wp-admin/admin.php?page=wc-settings&tab=advanced&section=blueprint');
  await setDark();
  await expect(page.locator('.blueprint-upload-form')).toHaveCSS('background-color', surface);
  const toggle = page.locator('.blueprint-settings-slotfill .woocommerce-collapsible-content__toggle').first();
  await expect(toggle.locator('span').first()).toHaveCSS('color', foreground);
  await toggle.click();
  await expect(toggle).toHaveAttribute('aria-expanded', 'true');
  await page.goto('/wp-admin/admin.php?page=wc-admin&path=%2Fanalytics%2Fdownloads');
  await setDark();
  await expect(page.locator('.woocommerce-table__header').first()).toHaveCSS('background-color', surface);
  await expect(page.locator('.woocommerce-table__header span').first()).toHaveCSS('color', foreground);
  await page.goto('/wp-admin/admin.php?page=wc-admin&path=%2Fanalytics%2Foverview');
  await setDark();
  await expect(page.locator('.woocommerce-table.is-empty').first()).toHaveCSS('background-color', surface);
});

test('notification channels can be selected independently and restored', async ({ page }) => {
  await page.goto('/wp-admin/options-general.php?page=adminova');
  const channels = ['email', 'telegram', 'slack'].map(name => page.locator(`input[name="adminova_notify[channels][${name}]"]`));
  const initial = await Promise.all(channels.map(box => box.isChecked()));
  try {
    await channels[0].uncheck();
    await channels[1].check();
    await channels[2].check();
    await page.getByRole('button', { name: 'Save Changes' }).click();
    await expect(channels[0]).not.toBeChecked();
    await expect(channels[1]).toBeChecked();
    await expect(channels[2]).toBeChecked();
    await expect(page.getByLabel('Slack incoming webhook URL')).toBeVisible();
  } finally {
    for (let i = 0; i < channels.length; i++) await channels[i].setChecked(initial[i]);
    await page.getByRole('button', { name: 'Save Changes' }).click();
    for (let i = 0; i < channels.length; i++) await expect(channels[i]).toHaveJSProperty('checked', initial[i]);
  }
});

test('overview action icons align and dashboard sections have spacing', async ({ page }) => {
  await page.goto('/wp-admin/');
  const buttons = page.locator('#adminova_overview .adminova-actions .button');
  for (const button of await buttons.all()) {
    const geometry = await button.evaluate(el => {
      const a = el.getBoundingClientRect(), b = el.querySelector('.dashicons').getBoundingClientRect();
      return Math.abs((a.top + a.bottom) / 2 - (b.top + b.bottom) / 2);
    });
    expect(geometry).toBeLessThanOrEqual(2);
  }
  await expect(page.locator('#adminova_overview h4').first()).toHaveCSS('margin-top', '22px');
});

test('Gutenberg dark theme styles editor controls without recolouring the canvas', async ({ page }) => {
  await page.goto('/wp-admin/post-new.php');
  await expect(page.locator('.editor-header')).toBeVisible();
  const body = page.locator('body');
  const canvas = page.frameLocator('iframe[name="editor-canvas"]').locator('body');
  await expect(canvas).toBeVisible();
  await body.evaluate(el => el.classList.remove('adminova-dark'));
  const originalCanvas = await canvas.evaluate(el => getComputedStyle(el).backgroundColor);
  await expect(page.locator('.editor-header')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
  await body.evaluate(el => el.classList.add('adminova-dark'));
  await expect(page.locator('.editor-header')).toHaveCSS('background-color', 'rgb(26, 29, 39)');
  await expect(page.locator('.interface-complementary-area.editor-sidebar')).toHaveCSS('background-color', 'rgb(26, 29, 39)');
  expect(await canvas.evaluate(el => getComputedStyle(el).backgroundColor)).toBe(originalCanvas);
  await page.getByRole('button', { name: 'Block Inserter', exact: true }).click();
  await expect(page.locator('.block-editor-tabbed-sidebar')).toHaveCSS('background-color', 'rgb(26, 29, 39)');
  await expect(page.locator('.block-editor-tabbed-sidebar__close-button')).toHaveCSS('color', 'rgb(229, 231, 235)');
  await page.getByRole('button', { name: 'Close Block Inserter' }).click();
  await page.getByRole('button', { name: 'Set featured image' }).click();
  await expect(page.locator('.media-modal-content')).toHaveCSS('background-color', 'rgb(26, 29, 39)');
  await page.getByRole('tab', { name: 'Media Library' }).click();
  await expect(page.locator('.attachments-browser')).toHaveCSS('background-color', 'rgb(26, 29, 39)');
  await page.locator('.media-modal-close').click();
  await page.getByRole('button', { name: 'Options', exact: true }).click();
  await page.getByRole('menuitem', { name: 'Preferences' }).click();
  await expect(page.locator('.components-modal__header')).toHaveCSS('background-color', 'rgb(26, 29, 39)');
  await expect(page.getByRole('dialog')).toBeVisible();
});
