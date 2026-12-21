import type { CatalogProduct } from '../../lib/api'

export type Product = {
  id: string
  name: string
  category: string
  unit: string
  price: number
  imageUrl: string | null
  emoji: string
  backgroundColor: string
}

export type CartEntry = {
  product: Product
  quantity: number
}

const categoryAppearance: Record<string, { backgroundColor: string; emoji: string }> = {
  'frutas-e-verduras': { backgroundColor: '#f2f1df', emoji: '🥬' },
  'laticinios': { backgroundColor: '#e7eef5', emoji: '🥛' },
  'padaria': { backgroundColor: '#f3e8d9', emoji: '🍞' },
}

export function toProduct(product: CatalogProduct): Product {
  if (!Number.isSafeInteger(product.id) || product.id < 1) {
    throw new Error(`O produto ${product.name} possui um identificador inválido.`)
  }

  const price = Number(product.price)
  if (!Number.isFinite(price) || price < 0) {
    throw new Error(`O produto ${product.name} possui um preço inválido.`)
  }

  const appearance = categoryAppearance[product.category.slug] ?? {
    backgroundColor: '#edf4eb',
    emoji: '🛒',
  }

  return {
    ...appearance,
    category: product.category.name,
    id: String(product.id),
    imageUrl: product.image_url,
    name: product.name,
    price,
    unit: product.unit,
  }
}
