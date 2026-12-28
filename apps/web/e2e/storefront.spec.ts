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
  await expect(cart.getByRole('button', { name: 'Fechar sacola' })).toBeFocused()
  await expect(cart.getByText('Banana prata')).toBeVisible()
  await expect(cart.getByText('1 item selecionado')).toBeVisible()

  await page.keyboard.press('Escape')
  await expect(cart).toBeHidden()
  const cartTrigger = page.getByRole('button', { name: 'Abrir carrinho. 1 produto' })
  await expect(cartTrigger).toBeFocused()
  await cartTrigger.click()
  await expect(cart).toBeVisible()

  for (const width of [320, 360, 390, 768, 1280, 2560]) {
    await page.setViewportSize({ width, height: 900 })

    const geometry = await cart.evaluate((dialog) => {
      const bounds = dialog.getBoundingClientRect()
      return {
        left: bounds.left,
        right: bounds.right,
        clientWidth: dialog.clientWidth,
        scrollWidth: dialog.scrollWidth,
        viewportWidth: document.documentElement.clientWidth,
      }
    })

    expect(geometry.left, `cart should remain on-screen at ${width}px`).toBeGreaterThanOrEqual(0)
    expect(geometry.right, `cart should remain on-screen at ${width}px`).toBeLessThanOrEqual(
      geometry.viewportWidth,
    )
    expect(
      geometry.scrollWidth,
      `cart content should not overflow horizontally at ${width}px`,
    ).toBeLessThanOrEqual(geometry.clientWidth)
  }

})

test('guest checkout requires sign-in and preserves the cart when returning', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('.')

  const product = page.getByRole('heading', { name: 'Banana prata' })
  await expect(product).toBeVisible({ timeout: 90_000 })
  await page.getByRole('button', { name: 'Adicionar Banana prata ao carrinho' }).click()
  await page.getByRole('button', { name: 'Abrir carrinho. 1 produto' }).click()

  const cart = page.getByRole('dialog', { name: 'Sua sacola' })
  await expect(cart).toBeVisible()
  await cart.getByRole('button', { name: 'Finalizar pedido' }).click()

  await expect(page.getByRole('heading', { name: 'Acesse sua conta' })).toBeVisible()
  await expect(page.getByText('Entre ou crie uma conta para confirmar seu pedido com segurança.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Confirmar pedido' })).toHaveCount(0)

  const checkoutControls = [
    page.getByRole('button', { name: 'Voltar à sacola' }),
    page.getByRole('textbox', { name: 'E-mail' }),
    page.getByRole('textbox', { name: 'Senha' }),
    page.getByRole('button', { name: 'Entrar e continuar' }),
  ]

  for (const width of [305, 320, 360, 390, 768]) {
    await page.setViewportSize({ width, height: 844 })

    const dimensions = await page.evaluate(() => ({
      documentWidth: document.documentElement.scrollWidth,
      contentWidth: document.documentElement.clientWidth,
    }))

    for (const control of checkoutControls) {
      await expect(control, `checkout control should be visible at ${width}px`).toBeVisible()
      const bounds = await control.boundingBox()
      expect(bounds, `checkout control should have layout at ${width}px`).not.toBeNull()
      if (!bounds) continue

      expect(bounds.x, `checkout control should stay on-screen at ${width}px`).toBeGreaterThanOrEqual(0)
      expect(
        bounds.x + bounds.width,
        `checkout control should stay within the usable width at ${width}px`,
      ).toBeLessThanOrEqual(dimensions.contentWidth)
    }

    expect(
      dimensions.documentWidth,
      `guest checkout should not overflow horizontally at ${width}px`,
    ).toBeLessThanOrEqual(dimensions.contentWidth)
  }

  await page.getByRole('button', { name: 'Voltar à sacola' }).click()
  await expect(cart).toBeVisible()
  await expect(cart.getByText('Banana prata')).toBeVisible()
  await expect(cart.getByText('1 item selecionado')).toBeVisible()
})

test('keyboard users can skip storefront navigation to the main content', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 })
  await page.goto('.')
  await expect(
    page.getByRole('heading', { name: 'Fresquinho na sua casa. Simples assim.' }),
  ).toBeVisible()

  const skipLink = page.getByRole('link', { name: 'Pular para o conteúdo principal' })
  await page.keyboard.press('Tab')
  await expect(skipLink).toBeFocused({ timeout: 5_000 })
  await expect(skipLink).toBeVisible()
  await page.keyboard.press('Enter')

  await expect(page.locator('#main-content')).toBeFocused({ timeout: 5_000 })
})

test('keyboard navigation into and out of the store dashboard keeps focus discoverable', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 })
  await page.goto('.')

  const dashboardButton = page.getByRole('button', { name: 'Abrir painel da loja' })
  await dashboardButton.focus()
  await page.keyboard.press('Enter')

  await expect(page.getByRole('heading', { name: 'Painel da loja' })).toBeVisible()
  await expect(page.locator('#main-content')).toBeFocused({ timeout: 5_000 })
  await expect(page.getByRole('textbox', { name: 'Loja' })).toBeVisible()
  await expect(page.getByRole('textbox', { name: 'E-mail' })).toBeVisible()
  await expect(page.getByLabel('Senha')).toBeVisible()

  const backButton = page.getByRole('button', { name: 'Voltar à loja' })
  await backButton.focus()
  await page.keyboard.press('Enter')

  await expect(
    page.getByRole('heading', { name: 'Fresquinho na sua casa. Simples assim.' }),
  ).toBeVisible()
  await expect(page.locator('#main-content')).toBeFocused({ timeout: 5_000 })
})

test('store dashboard sign-in stays within the viewport across supported widths', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('.')

  await page.getByRole('button', { name: 'Abrir painel da loja' }).click()
  await expect(page.getByRole('heading', { name: 'Painel da loja' })).toBeVisible()

  const storeField = page.getByRole('textbox', { name: 'Loja' })
  const emailField = page.getByRole('textbox', { name: 'E-mail' })
  const passwordField = page.getByLabel('Senha')

  for (const width of [320, 360, 390, 768, 1280, 2560]) {
    await page.setViewportSize({ width, height: 900 })

    for (const field of [storeField, emailField, passwordField]) {
      await expect(field).toBeVisible()
      const bounds = await field.boundingBox()
      expect(bounds, `dashboard field should render at ${width}px`).not.toBeNull()
      if (!bounds) continue

      expect(bounds.x, `dashboard field should stay onscreen at ${width}px`).toBeGreaterThanOrEqual(0)
      expect(bounds.x + bounds.width, `dashboard field should stay onscreen at ${width}px`).toBeLessThanOrEqual(width)
    }

    const dimensions = await page.evaluate(() => ({
      documentWidth: document.documentElement.scrollWidth,
      viewportWidth: window.innerWidth,
    }))

    expect(
      dimensions.documentWidth,
      `dashboard should not overflow horizontally at ${width}px`,
    ).toBeLessThanOrEqual(dimensions.viewportWidth)
  }
})

test('searches the live catalog without horizontal overflow across viewport widths', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('.')
  await expect(page.getByRole('heading', { name: 'Fresquinho na sua casa. Simples assim.' })).toBeVisible()

  const search = page.getByRole('searchbox', { name: 'Buscar produtos' })
  await search.fill('banana')
  await expect(page.getByRole('heading', { name: 'Banana prata' })).toBeVisible({ timeout: 90_000 })

  for (const width of [320, 360, 390, 768, 1280, 2560]) {
    await page.setViewportSize({ width, height: 900 })

    const dimensions = await page.evaluate(() => ({
      documentWidth: document.documentElement.scrollWidth,
      contentWidth: document.documentElement.clientWidth,
    }))

    expect(
      dimensions.documentWidth,
      `document should not overflow horizontally at ${width}px`,
    ).toBeLessThanOrEqual(dimensions.contentWidth)
  }
})

test('visible storefront text meets WCAG AA contrast on solid backgrounds', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('.')
  await expect(
    page
      .getByRole('heading', { name: 'Banana prata' })
      .or(page.getByText('Os produtos estão indisponíveis no momento.')),
  ).toBeVisible({ timeout: 90_000 })

  for (const width of [320, 360, 390, 768, 1280, 2560]) {
    await page.setViewportSize({ width, height: 900 })

    const failures = await page.evaluate(() => {
      const parseColor = (value: string): [number, number, number] | null => {
        const match = value.match(/rgba?\(([^)]+)\)/)
        if (!match) return null

        const channels = match[1].split(',').map((channel) => channel.trim())
        if (channels[3] && Number(channels[3]) < 0.99) return null

        return channels.slice(0, 3).map((channel) =>
          channel.endsWith('%') ? Number.parseFloat(channel) * 2.55 : Number.parseFloat(channel),
        ) as [number, number, number]
      }

      const luminance = ([red, green, blue]: [number, number, number]) => {
        const linear = [red, green, blue].map((channel) => {
          const value = channel / 255
          return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
        })
        return linear[0] * 0.2126 + linear[1] * 0.7152 + linear[2] * 0.0722
      }

      return [...document.querySelectorAll('h1,h2,h3,p,a,button,label,small,span')]
        .filter((element) => {
          const style = window.getComputedStyle(element)
          const bounds = element.getBoundingClientRect()
          return (
            element.textContent?.trim() &&
            bounds.width > 0 &&
            bounds.height > 0 &&
            style.display !== 'none' &&
            style.visibility !== 'hidden'
          )
        })
        .flatMap((element) => {
          const style = window.getComputedStyle(element)
          const text = element.textContent?.trim() ?? ''
          const foreground = parseColor(style.color)
          let background: [number, number, number] | null = null

          for (let ancestor: Element | null = element; ancestor; ancestor = ancestor.parentElement) {
            const ancestorStyle = window.getComputedStyle(ancestor)
            if (ancestorStyle.backgroundImage !== 'none') return []
            background = parseColor(ancestorStyle.backgroundColor)
            if (background) break
          }

          if (!foreground || !background || text === '|') return []

          const foregroundLuminance = luminance(foreground)
          const backgroundLuminance = luminance(background)
          const ratio =
            (Math.max(foregroundLuminance, backgroundLuminance) + 0.05) /
            (Math.min(foregroundLuminance, backgroundLuminance) + 0.05)
          const isLargeText =
            Number.parseFloat(style.fontSize) >= 24 ||
            (Number.parseFloat(style.fontSize) >= 18.67 && Number(style.fontWeight) >= 700)

          return ratio < (isLargeText ? 3 : 4.5)
            ? [{ text: text.replace(/\s+/g, ' ').slice(0, 80), ratio }]
            : []
        })
    })

    expect(failures, `visible solid-background text should meet WCAG AA at ${width}px`).toEqual([])
  }
})

