import { expect, test } from '@playwright/test'

test('loads the live catalog and keeps cart dialog keyboard-accessible', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('.')

  await expect(
    page.getByRole('heading', { name: 'Fresquinho na sua casa. Simples assim.' }),
  ).toBeVisible()

  const product = page.getByRole('heading', { name: 'Banana prata' })
  await expect(product).toBeVisible({ timeout: 90_000 })

  const addButton = page.getByRole('button', { name: 'Adicionar Banana prata ao carrinho' })
  await addButton.click()
  await page.getByRole('button', { name: 'Abrir carrinho. 1 produto' }).click()

  const cart = page.getByRole('dialog', { name: 'Sua sacola' })
  await expect(cart).toBeVisible()
  await expect(cart.getByText('Banana prata')).toBeVisible()
  await expect(cart.getByText('1 item selecionado')).toBeVisible()

  await page.keyboard.press('Escape')
  await expect(cart).toBeHidden()
  await expect(page.getByRole('button', { name: 'Abrir carrinho. 1 produto' })).toBeFocused()
})

test('searches the live catalog without horizontal overflow on mobile', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('.')
  await expect(page.getByRole('heading', { name: 'Fresquinho na sua casa. Simples assim.' })).toBeVisible()

  const search = page.getByRole('searchbox', { name: 'Buscar produtos' })
  await search.fill('banana')
  await expect(page.getByRole('heading', { name: 'Banana prata' })).toBeVisible({ timeout: 90_000 })

  const dimensions = await page.evaluate(() => ({
    documentWidth: document.documentElement.scrollWidth,
    viewportWidth: window.innerWidth,
  }))
  expect(dimensions.documentWidth).toBeLessThanOrEqual(dimensions.viewportWidth)
})

