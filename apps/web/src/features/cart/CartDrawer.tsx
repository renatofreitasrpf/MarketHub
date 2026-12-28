import { useLayoutEffect, useRef } from 'react'
import { ArrowRight, Minus, Plus, ShoppingBasket, X } from 'lucide-react'
import { formatCurrency } from '../../lib/currency'
import type { CartEntry, Product } from '../catalog/products'

type CartDrawerProps = {
  entries: CartEntry[]
  itemCount: number
  onAdd: (product: Product) => void
  onChangeQuantity: (productId: string, change: number) => void
  onCheckout: () => void
  onClose: () => void
  total: number
}

export function CartDrawer({
  entries,
  itemCount,
  onAdd,
  onChangeQuantity,
  onCheckout,
  onClose,
  total,
}: CartDrawerProps) {
  const dialogRef = useRef<HTMLElement>(null)
  const closeButtonRef = useRef<HTMLButtonElement>(null)

  useLayoutEffect(() => {
    const previousFocus = document.activeElement
    const previousBodyOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    closeButtonRef.current?.focus()

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault()
        onClose()
        return
      }

      if (event.key !== 'Tab') {
        return
      }

      const focusableElements =
        dialogRef.current?.querySelectorAll<HTMLElement>(
          'a[href]:not([aria-hidden="true"]), button:not(:disabled):not([aria-hidden="true"]), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [contenteditable="true"], [tabindex]:not([tabindex="-1"])',
        )

      if (!focusableElements || focusableElements.length === 0) {
        return
      }

      const firstElement = focusableElements.item(0)
      const lastElement = focusableElements.item(focusableElements.length - 1)

      if (!firstElement || !lastElement) {
        return
      }

      if (!dialogRef.current?.contains(document.activeElement)) {
        event.preventDefault()
        const target = event.shiftKey ? lastElement : firstElement
        target.focus()
      } else if (event.shiftKey && document.activeElement === firstElement) {
        event.preventDefault()
        lastElement.focus()
      } else if (!event.shiftKey && document.activeElement === lastElement) {
        event.preventDefault()
        firstElement.focus()
      }
    }

    document.addEventListener('keydown', handleKeyDown)
    return () => {
      document.removeEventListener('keydown', handleKeyDown)
      document.body.style.overflow = previousBodyOverflow
      if (previousFocus instanceof HTMLElement) {
        previousFocus.focus()
        window.requestAnimationFrame(() => {
          if (document.activeElement === document.body) {
            previousFocus.focus()
          }
        })
      }
    }
  }, [onClose])

  return (
    <div className="fixed inset-0 z-50">
      <button
        aria-label="Fechar carrinho"
        aria-hidden="true"
        className="absolute inset-0 size-full cursor-default bg-[#10231b]/45"
        onClick={onClose}
        tabIndex={-1}
        type="button"
      />
      <section
        aria-describedby="cart-dialog-summary"
        aria-labelledby="cart-dialog-title"
        aria-modal="true"
        className="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white shadow-2xl"
        ref={dialogRef}
        role="dialog"
      >
        <div className="flex items-center justify-between border-b border-[#e7ebe4] px-5 py-5">
          <div>
            <h2 className="text-xl font-semibold" id="cart-dialog-title">Sua sacola</h2>
            <p aria-live="polite" className="mt-1 text-sm text-[#58695c]" id="cart-dialog-summary">
              {itemCount}{' '}
              {itemCount === 1 ? 'item selecionado' : 'itens selecionados'}
            </p>
          </div>
          <button
            aria-label="Fechar sacola"
            className="flex size-10 items-center justify-center rounded-xl text-[#68796e] transition hover:bg-[#f2f5f0]"
            onClick={onClose}
            ref={closeButtonRef}
            type="button"
          >
            <X aria-hidden="true" size={20} />
          </button>
        </div>

        {entries.length > 0 ? (
          <>
            <ul className="flex-1 divide-y divide-[#edf0eb] overflow-y-auto px-5">
              {entries.map(({ product, quantity }) => (
                <li className="flex items-center gap-3 py-4" key={product.id}>
                  <span
                    aria-hidden="true"
                    className="flex size-14 shrink-0 items-center justify-center rounded-xl text-3xl"
                    style={{ backgroundColor: product.backgroundColor }}
                  >
                    {product.emoji}
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold">
                      {product.name}
                    </p>
                    <p className="mt-1 text-xs text-[#58695c]">
                      {formatCurrency(product.price)} / {product.unit}
                    </p>
                  </div>
                  <div className="flex items-center gap-2">
                    <button
                      aria-label={`Diminuir quantidade de ${product.name}`}
                      className="flex size-8 items-center justify-center rounded-lg border border-[#e2e8e1] text-[#285c45] hover:bg-[#f3f6f2]"
                      onClick={() => onChangeQuantity(product.id, -1)}
                      type="button"
                    >
                      <Minus aria-hidden="true" size={14} />
                    </button>
                    <span className="w-5 text-center text-sm font-semibold">
                      {quantity}
                    </span>
                    <button
                      aria-label={`Aumentar quantidade de ${product.name}`}
                      className="flex size-8 items-center justify-center rounded-lg border border-[#e2e8e1] text-[#285c45] hover:bg-[#f3f6f2]"
                      onClick={() => onAdd(product)}
                      type="button"
                    >
                      <Plus aria-hidden="true" size={14} />
                    </button>
                  </div>
                </li>
              ))}
            </ul>
            <div className="border-t border-[#e7ebe4] px-5 py-5">
              <div className="flex items-center justify-between text-sm">
                <span className="text-[#68796e]">Subtotal</span>
                <span className="font-semibold">{formatCurrency(total)}</span>
              </div>
              <p className="mt-2 text-xs text-[#58695c]">
                Entrega e descontos são calculados na próxima etapa.
              </p>
              <button
                className="mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-[#1c4434] px-4 py-3.5 text-sm font-semibold text-white transition hover:bg-[#285c45]"
                onClick={onCheckout}
                type="button"
              >
                Finalizar pedido
                <ArrowRight aria-hidden="true" size={17} />
              </button>
            </div>
          </>
        ) : (
          <div className="flex flex-1 flex-col items-center justify-center px-8 text-center">
            <span className="flex size-16 items-center justify-center rounded-2xl bg-[#edf4eb] text-[#4d8c5f]">
              <ShoppingBasket aria-hidden="true" size={30} />
            </span>
            <p className="mt-4 font-semibold">Sua sacola está vazia</p>
            <p className="mt-2 text-sm text-[#58695c]">
              Explore os produtos e adicione seus favoritos.
            </p>
          </div>
        )}
      </section>
    </div>
  )
}
