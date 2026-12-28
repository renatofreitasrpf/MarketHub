import { describe, expect, it } from 'vitest'
import type { CatalogCategory, CatalogProduct } from '../../lib/api'
import { toProduct } from './products'

const category: CatalogCategory = {
  id: 1,
  name: 'Frutas e verduras',
  slug: 'frutas-e-verduras',
}

function product(name: string, productCategory = category): CatalogProduct {
  return {
    category: productCategory,
    id: 1,
    image_url: null,
    name,
    price: '1.00',
    slug: name.toLocaleLowerCase('pt-BR'),
    unit: 'unidade',
  }
}

describe('catalog product artwork', () => {
  it.each([
    ['Banana prata', '🍌'],
    ['Abacate hass', '🥑'],
    ['Morango selecionado', '🍓'],
    ['Tomate italiano', '🍅'],
    ['Pão de fermentação natural', '🍞'],
    ['Leite integral', '🥛'],
    ['Ovos caipiras', '🥚'],
    ['Café torrado e moído', '☕'],
  ])('uses product-specific artwork for %s', (name, emoji) => {
    expect(toProduct(product(name)).emoji).toBe(emoji)
  })

  it('uses the category artwork for an unrecognized product', () => {
    expect(toProduct(product('Produto sem ilustração')).emoji).toBe('🥬')
  })
})
