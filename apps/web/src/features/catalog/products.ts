export type Product = {
  id: string
  name: string
  category: string
  unit: string
  price: number
  emoji: string
  backgroundColor: string
  badge?: string
}

export const products: Product[] = [
  {
    id: 'banana-prata',
    name: 'Banana prata',
    category: 'Frutas e verduras',
    unit: '1 kg',
    price: 6.99,
    emoji: '🍌',
    backgroundColor: '#f8f0d8',
    badge: 'Da estação',
  },
  {
    id: 'abacate-hass',
    name: 'Abacate hass',
    category: 'Frutas e verduras',
    unit: 'unidade',
    price: 8.49,
    emoji: '🥑',
    backgroundColor: '#e8f0df',
  },
  {
    id: 'morango',
    name: 'Morango selecionado',
    category: 'Frutas e verduras',
    unit: 'bandeja',
    price: 11.9,
    emoji: '🍓',
    backgroundColor: '#f8e7e5',
    badge: 'Mais pedido',
  },
  {
    id: 'tomate-italiano',
    name: 'Tomate italiano',
    category: 'Frutas e verduras',
    unit: '1 kg',
    price: 7.49,
    emoji: '🍅',
    backgroundColor: '#f8e9df',
  },
  {
    id: 'pao-artesanal',
    name: 'Pão de fermentação natural',
    category: 'Padaria',
    unit: 'unidade',
    price: 14.9,
    emoji: '🍞',
    backgroundColor: '#f3e8d9',
    badge: 'Feito hoje',
  },
  {
    id: 'leite-integral',
    name: 'Leite integral',
    category: 'Laticínios',
    unit: '1 L',
    price: 5.89,
    emoji: '🥛',
    backgroundColor: '#e7eef5',
  },
  {
    id: 'ovos-caipiras',
    name: 'Ovos caipiras',
    category: 'Laticínios',
    unit: 'dúzia',
    price: 14.5,
    emoji: '🥚',
    backgroundColor: '#f5efdf',
  },
  {
    id: 'cafe-torrado',
    name: 'Café torrado e moído',
    category: 'Mercearia',
    unit: '500 g',
    price: 19.9,
    emoji: '☕',
    backgroundColor: '#eee8e2',
  },
]
