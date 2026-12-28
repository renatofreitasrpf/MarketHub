import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { describe, expect, it, vi } from 'vitest'
import type { CartEntry } from '../catalog/products'
import { CartDrawer } from './CartDrawer'

const entries: CartEntry[] = [
  {
    product: {
      backgroundColor: '#f2f1df',
      category: 'Frutas e verduras',
      emoji: '🍌',
      id: '7',
      imageUrl: null,
      name: 'Banana prata',
      price: 6.99,
      unit: '1 kg',
    },
    quantity: 1,
  },
]

function CartHarness() {
  const [isOpen, setIsOpen] = useState(false)

  return (
    <>
      <button onClick={() => setIsOpen(true)} type="button">
        Abrir carrinho
      </button>
      {isOpen && (
        <CartDrawer
          entries={entries}
          itemCount={1}
          onAdd={() => undefined}
          onChangeQuantity={() => undefined}
          onCheckout={() => undefined}
          onClose={() => setIsOpen(false)}
          total={6.99}
        />
      )}
    </>
  )
}

describe('CartDrawer', () => {
  it('restores focus to the opener after closing with Escape', async () => {
    vi.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => {
      callback(0)
      return 0
    })

    const user = userEvent.setup()
    render(<CartHarness />)

    const opener = screen.getByRole('button', { name: 'Abrir carrinho' })
    await user.click(opener)
    expect(screen.getByRole('dialog', { name: 'Sua sacola' })).toBeInTheDocument()

    await user.keyboard('{Escape}')

    expect(screen.queryByRole('dialog', { name: 'Sua sacola' })).not.toBeInTheDocument()
    expect(opener).toHaveFocus()
    expect(document.body.style.overflow).toBe('')
  })

  it('traps keyboard focus and locks background scrolling while open', async () => {
    const user = userEvent.setup()
    render(<CartHarness />)

    await user.click(screen.getByRole('button', { name: 'Abrir carrinho' }))
    const dialog = screen.getByRole('dialog', { name: 'Sua sacola' })
    const closeButton = within(dialog).getByRole('button', { name: 'Fechar sacola' })
    const checkoutButton = within(dialog).getByRole('button', { name: 'Finalizar pedido' })

    expect(dialog).toHaveAttribute('aria-describedby', 'cart-dialog-summary')
    expect(document.body.style.overflow).toBe('hidden')
    expect(closeButton).toHaveFocus()

    await user.keyboard('{Shift>}{Tab}{/Shift}')
    expect(checkoutButton).toHaveFocus()

    await user.keyboard('{Tab}')
    expect(closeButton).toHaveFocus()

    await user.keyboard('{Escape}')
    expect(document.body.style.overflow).toBe('')
  })
})
