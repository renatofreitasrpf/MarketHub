import { Check, Plus } from 'lucide-react'
import { useState } from 'react'
import type { Product } from './products'
import { formatCurrency } from '../../lib/currency'

type ProductCardProps = {
  onAdd: (product: Product) => void
  product: Product
  quantity: number
}

export function ProductCard({
  onAdd,
  product,
  quantity,
}: ProductCardProps) {
  const [failedImageUrl, setFailedImageUrl] = useState<string | null>(null)
  const showImage = Boolean(product.imageUrl) && failedImageUrl !== product.imageUrl

  return (
    <article className="group rounded-[1.35rem] border border-[#e7ebe4] bg-white p-2.5 transition duration-200 hover:-translate-y-0.5 hover:border-[#c5d7c6] hover:shadow-xl hover:shadow-[#244734]/[0.07] motion-reduce:transform-none sm:p-3">
      <div
        className="relative flex aspect-[1.08] items-center justify-center overflow-hidden rounded-[1rem]"
        style={{ backgroundColor: product.backgroundColor }}
      >
        {showImage ? (
          <img
            alt=""
            className="size-full object-cover transition duration-300 group-hover:scale-[1.03] motion-reduce:transform-none"
            loading="lazy"
            onError={() => setFailedImageUrl(product.imageUrl)}
            referrerPolicy="no-referrer"
            src={product.imageUrl ?? undefined}
          />
        ) : (
          <>
            <span aria-hidden="true" className="absolute -right-8 -top-10 size-36 rounded-full bg-white/35 blur-2xl" />
            <span
              aria-hidden="true"
              className="relative select-none text-[4.25rem] drop-shadow-sm transition duration-300 group-hover:scale-105 sm:text-[5rem]"
            >
              {product.emoji}
            </span>
          </>
        )}
        <span className="absolute bottom-2 left-2 rounded-full border border-white/70 bg-white/90 px-2.5 py-1 text-[10px] font-semibold text-[#52675a] shadow-sm backdrop-blur">
          {product.unit}
        </span>
      </div>

      <div className="px-1 pb-1 pt-3.5">
        <p className="truncate text-[10px] font-semibold uppercase tracking-[0.1em] text-[#536557] sm:text-[11px]">
          {product.category}
        </p>
        <h3 className="mt-1 min-h-10 text-sm font-semibold leading-5 text-[#243d30] sm:text-[15px]">
          {product.name}
        </h3>

        <div className="mt-3 flex items-center justify-between gap-2">
          <p className="text-lg font-bold tracking-tight text-[#1c4434] sm:text-xl">
            {formatCurrency(product.price)}
          </p>
          <button
            aria-label={`Adicionar ${product.name} ao carrinho`}
            className="inline-flex min-h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-[#eaf2e9] px-2.5 text-xs font-semibold text-[#285c45] transition hover:bg-[#1c4434] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4d8c5f] sm:px-3"
            onClick={() => onAdd(product)}
            type="button"
          >
            {quantity > 0 ? <Check aria-hidden="true" size={16} /> : <Plus aria-hidden="true" size={16} />}
            <span className="hidden sm:inline">Adicionar</span>
          </button>
        </div>
        {quantity > 0 && (
          <p aria-live="polite" className="mt-2 text-xs font-semibold text-[#4d8c5f]">
            {quantity} {quantity === 1 ? 'unidade' : 'unidades'} na sacola
          </p>
        )}
      </div>
    </article>
  )
}
