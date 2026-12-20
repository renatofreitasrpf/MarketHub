import { Plus } from 'lucide-react'
import type { Product } from './products'
import { formatCurrency } from '../../lib/currency'

type ProductCardProps = {
  onAdd: (productId: string) => void
  product: Product
  quantity: number
}

export function ProductCard({
  onAdd,
  product,
  quantity,
}: ProductCardProps) {
  return (
    <article className="rounded-2xl border border-[#e7ebe4] bg-white p-2.5 transition hover:-translate-y-0.5 hover:border-[#c5d7c6] hover:shadow-lg hover:shadow-[#244734]/5 sm:p-3">
      <div
        className="relative flex aspect-[1.08] items-center justify-center overflow-hidden rounded-xl"
        style={{ backgroundColor: product.backgroundColor }}
      >
        {product.badge && (
          <span className="absolute left-2.5 top-2.5 rounded-full bg-white/85 px-2.5 py-1 text-[10px] font-semibold text-[#4c7554] backdrop-blur sm:left-3 sm:top-3 sm:text-xs">
            {product.badge}
          </span>
        )}
        <span
          aria-hidden="true"
          className="select-none text-6xl drop-shadow-sm transition duration-300 hover:scale-105 sm:text-7xl"
        >
          {product.emoji}
        </span>
      </div>

      <div className="px-1 pb-1 pt-3">
        <p className="text-[10px] font-medium uppercase tracking-wide text-[#8a978d] sm:text-xs">
          {product.category}
        </p>
        <h3 className="mt-1 min-h-10 text-sm font-semibold leading-5 text-[#243d30] sm:text-base">
          {product.name}
        </h3>
        <p className="mt-1 text-xs text-[#87938a]">{product.unit}</p>

        <div className="mt-3 flex items-end justify-between gap-2">
          <p className="text-base font-bold tracking-tight text-[#1c4434] sm:text-lg">
            {formatCurrency(product.price)}
          </p>
          <button
            aria-label={`Adicionar ${product.name} ao carrinho`}
            className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#eaf2e9] text-[#285c45] transition hover:bg-[#1c4434] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4d8c5f]"
            onClick={() => onAdd(product.id)}
            type="button"
          >
            <Plus aria-hidden="true" size={19} />
          </button>
        </div>
        {quantity > 0 && (
          <p aria-live="polite" className="mt-2 text-xs font-medium text-[#4d8c5f]">
            {quantity} na sacola
          </p>
        )}
      </div>
    </article>
  )
}
