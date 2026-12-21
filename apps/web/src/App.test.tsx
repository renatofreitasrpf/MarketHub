import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import App from './App'

describe('storefront catalog', () => {
  it('filters products by search query', async () => {
    const user = userEvent.setup()
    render(<App />)

    await user.type(
      screen.getByRole('searchbox', { name: 'Buscar produtos' }),
      'banana',
    )

    expect(
      screen.getByRole('heading', { name: 'Banana prata' }),
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('heading', { name: 'Leite integral' }),
    ).not.toBeInTheDocument()
  })

  it('shows the cart subtotal after adding products', async () => {
    const user = userEvent.setup()
    render(<App />)

    const addBananaButton = screen.getByRole('button', {
      name: 'Adicionar Banana prata ao carrinho',
    })
    await user.click(addBananaButton)
    await user.click(addBananaButton)
    await user.click(screen.getByRole('button', { name: /Abrir carrinho/ }))

    const cartDialog = screen.getByRole('dialog', { name: 'Sua sacola' })
    expect(within(cartDialog).getByText('Banana prata')).toBeInTheDocument()
    expect(within(cartDialog).getByText(/13,98/)).toBeInTheDocument()
  })

  it('closes the cart with Escape and restores focus', async () => {
    const user = userEvent.setup()
    render(<App />)

    const cartButton = screen.getByRole('button', { name: /Abrir carrinho/ })
    await user.click(cartButton)
    expect(screen.getByRole('dialog', { name: 'Sua sacola' })).toBeVisible()

    await user.keyboard('{Escape}')

    expect(
      screen.queryByRole('dialog', { name: 'Sua sacola' }),
    ).not.toBeInTheDocument()
    expect(cartButton).toHaveFocus()
  })

  it('filters products by category', async () => {
    const user = userEvent.setup()
    render(<App />)

    await user.click(screen.getByRole('button', { name: 'Padaria' }))

    expect(
      screen.getByRole('heading', { name: 'Pão de fermentação natural' }),
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('heading', { name: 'Banana prata' }),
    ).not.toBeInTheDocument()
  })

  it('opens the store dashboard and returns to the storefront', async () => {
    const user = userEvent.setup()
    render(<App />)

    await user.click(screen.getByRole('button', { name: 'Abrir painel da loja' }))
    expect(screen.getByRole('heading', { name: 'Painel da loja' })).toBeVisible()

    await user.click(screen.getByRole('button', { name: /Voltar à loja/ }))
    expect(
      screen.getByRole('heading', { name: 'Um pouco do que você ama' }),
    ).toBeVisible()
  })
})
