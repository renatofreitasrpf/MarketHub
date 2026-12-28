import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { CatalogCategory, CatalogProduct } from './lib/api'
import App from './App'

const categories: CatalogCategory[] = [
  { id: 1, name: 'Frutas e verduras', slug: 'frutas-e-verduras' },
  { id: 2, name: 'Padaria', slug: 'padaria' },
  { id: 3, name: 'Laticínios', slug: 'laticinios' },
]

const products: CatalogProduct[] = [
  {
    category: categories[0],
    id: 1,
    image_url: null,
    name: 'Banana prata',
    price: '6.99',
    slug: 'banana-prata',
    unit: '1 kg',
  },
  {
    category: categories[1],
    id: 2,
    image_url: null,
    name: 'Pão de fermentação natural',
    price: '14.90',
    slug: 'pao-artesanal',
    unit: 'unidade',
  },
  {
    category: categories[2],
    id: 3,
    image_url: null,
    name: 'Leite integral',
    price: '5.89',
    slug: 'leite-integral',
    unit: '1 L',
  },
]

function installCatalogMock(
  catalogProducts = products,
  failProductRequests = false,
) {
  const fetchMock = vi.fn(async (input: RequestInfo | URL) => {
    const url = new URL(String(input))
    let payload: unknown

    if (url.pathname.endsWith('/categories')) {
      payload = { data: categories }
    } else if (url.pathname.endsWith('/products')) {
      if (failProductRequests) {
        return {
          json: async () => ({ message: 'Catálogo temporariamente indisponível.' }),
          ok: false,
          status: 503,
        } as Response
      }

      const search = (url.searchParams.get('search') ?? '').toLocaleLowerCase('pt-BR')
      const category = url.searchParams.get('category')
      const filtered = catalogProducts.filter(
        (product) =>
          product.name.toLocaleLowerCase('pt-BR').includes(search) &&
          (!category || product.category.slug === category),
      )
      const page = Number(url.searchParams.get('page') ?? '1')
      const pageSize = Number(url.searchParams.get('per_page') ?? '12')
      payload = {
        data: filtered.slice((page - 1) * pageSize, page * pageSize),
        meta: {
          current_page: page,
          last_page: Math.max(1, Math.ceil(filtered.length / pageSize)),
          total: filtered.length,
        },
      }
    } else {
      throw new Error(`Unexpected request: ${url}`)
    }

    return {
      json: async () => payload,
      ok: true,
      status: 200,
    } as Response
  })

  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

afterEach(() => {
  vi.unstubAllGlobals()
  window.history.replaceState(null, '', '/')
})

describe('storefront catalog', () => {
  it('provides a keyboard skip link to the main content', () => {
    installCatalogMock()
    render(<App />)

    const skipLink = screen.getByRole('link', {
      name: 'Pular para o conteúdo principal',
    })
    expect(skipLink).toHaveAttribute('href', '#main-content')
    expect(document.getElementById('main-content')).toHaveAttribute('tabindex', '-1')
  })

  it('loads live products and filters them through the catalog API', async () => {
    const user = userEvent.setup()
    const fetchMock = installCatalogMock()
    render(<App />)

    expect(await screen.findByRole('heading', { name: 'Banana prata' })).toBeVisible()
    await user.type(
      screen.getByRole('searchbox', { name: 'Buscar produtos' }),
      'banana',
    )

    await waitFor(() => {
      expect(
        screen.queryByRole('heading', { name: 'Leite integral' }),
      ).not.toBeInTheDocument()
    })
    expect(
      fetchMock.mock.calls.some(([request]) => {
        const url = new URL(String(request))
        return (
          url.pathname.endsWith('/products') &&
          url.searchParams.get('search') === 'banana'
        )
      }),
    ).toBe(true)
  })

  it('shows the cart subtotal after adding products', async () => {
    const user = userEvent.setup()
    installCatalogMock()
    render(<App />)

    const addBananaButton = await screen.findByRole('button', {
      name: 'Adicionar Banana prata ao carrinho',
    })
    await user.click(addBananaButton)
    await user.click(addBananaButton)
    await user.click(screen.getByRole('button', { name: /Abrir carrinho/ }))

    const cartDialog = screen.getByRole('dialog', { name: 'Sua sacola' })
    expect(within(cartDialog).getByText('Banana prata')).toBeInTheDocument()
    expect(within(cartDialog).getByText(/13,98/)).toBeInTheDocument()
  })

  it('opens checkout from the cart and can return without losing items', async () => {
    const user = userEvent.setup()
    installCatalogMock()
    render(<App />)

    await user.click(
      await screen.findByRole('button', {
        name: 'Adicionar Banana prata ao carrinho',
      }),
    )
    await user.click(screen.getByRole('button', { name: /Abrir carrinho/ }))
    await user.click(screen.getByRole('button', { name: 'Finalizar pedido' }))

    expect(
      await screen.findByRole('heading', { name: 'Acesse sua conta' }),
    ).toBeVisible()
    await waitFor(() => {
      expect(document.getElementById('main-content')).toHaveFocus()
    })
    await user.click(screen.getByRole('button', { name: 'Voltar à sacola' }))
    const cartDialog = screen.getByRole('dialog', { name: 'Sua sacola' })
    expect(cartDialog).toBeVisible()
    expect(within(cartDialog).getByText('Banana prata')).toBeVisible()
    expect(
      within(cartDialog).getByRole('button', { name: 'Fechar sacola' }),
    ).toHaveFocus()
  })

  it('keeps cart items when moving between catalog pages', async () => {
    const user = userEvent.setup()
    const paginatedProducts = [
      ...products,
      ...Array.from({ length: 10 }, (_, index): CatalogProduct => ({
        category: categories[0],
        id: index + 4,
        image_url: null,
        name: `Produto ${index + 4}`,
        price: '1.00',
        slug: `produto-${index + 4}`,
        unit: 'unidade',
      })),
      {
        category: categories[0],
        id: 14,
        image_url: null,
        name: 'Produto 14',
        price: '1.00',
        slug: 'produto-14',
        unit: 'unidade',
      },
    ]
    installCatalogMock(paginatedProducts)
    render(<App />)

    await user.click(
      await screen.findByRole('button', { name: 'Adicionar Banana prata ao carrinho' }),
    )
    await user.click(screen.getByRole('button', { name: 'Próxima' }))
    expect(await screen.findByRole('heading', { name: 'Produto 14' })).toBeVisible()
    await user.click(screen.getByRole('button', { name: /Abrir carrinho/ }))

    const cartDialog = screen.getByRole('dialog', { name: 'Sua sacola' })
    expect(within(cartDialog).getByText('Banana prata')).toBeInTheDocument()
    expect(within(cartDialog).getAllByText(/6,99/)).toHaveLength(2)
  })

  it('filters products by category', async () => {
    const user = userEvent.setup()
    installCatalogMock()
    render(<App />)

    await user.click(await screen.findByRole('button', { name: 'Padaria' }))

    expect(
      await screen.findByRole('heading', { name: 'Pão de fermentação natural' }),
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('heading', { name: 'Banana prata' }),
    ).not.toBeInTheDocument()
  })

  it('surfaces catalog API errors', async () => {
    installCatalogMock(products, true)
    render(<App />)

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Catálogo temporariamente indisponível.',
    )
  })

  it('retries a failed catalog request without substituting mock products', async () => {
    const user = userEvent.setup()
    let productRequestCount = 0
    const fetchMock = vi.fn(async (input: RequestInfo | URL) => {
      const url = new URL(String(input))
      if (url.pathname.endsWith('/categories')) {
        return { json: async () => ({ data: categories }), ok: true, status: 200 } as Response
      }

      productRequestCount += 1
      if (productRequestCount === 1) {
        return {
          json: async () => ({ message: 'Catálogo temporariamente indisponível.' }),
          ok: false,
          status: 503,
        } as Response
      }

      return {
        json: async () => ({
          data: products,
          meta: { current_page: 1, last_page: 1, total: products.length },
        }),
        ok: true,
        status: 200,
      } as Response
    })
    vi.stubGlobal('fetch', fetchMock)
    render(<App />)

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Catálogo temporariamente indisponível.',
    )
    await user.click(screen.getByRole('button', { name: 'Tentar novamente' }))

    expect(await screen.findByRole('heading', { name: 'Banana prata' })).toBeVisible()
    expect(productRequestCount).toBe(2)
  })

  it('lets shoppers clear an empty search and category filter', async () => {
    const user = userEvent.setup()
    installCatalogMock()
    render(<App />)

    await user.type(screen.getByRole('searchbox', { name: 'Buscar produtos' }), 'abacaxi')
    await user.click(await screen.findByRole('button', { name: 'Padaria' }))
    await user.click(await screen.findByRole('button', { name: 'Limpar busca e filtros' }))

    expect(await screen.findByRole('heading', { name: 'Banana prata' })).toBeVisible()
  })

  it('closes the cart with Escape and restores focus', async () => {
    const user = userEvent.setup()
    installCatalogMock()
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

  it('opens the store dashboard and returns to the storefront', async () => {
    const user = userEvent.setup()
    installCatalogMock()
    render(<App />)

    await user.click(screen.getByRole('button', { name: 'Abrir painel da loja' }))
    expect(
      await screen.findByRole('heading', { name: 'Painel da loja' }),
    ).toBeVisible()

    await user.click(screen.getByRole('button', { name: /Voltar à loja/ }))
    expect(
      screen.getByRole('heading', { name: 'Um pouco do que você ama' }),
    ).toBeVisible()
  })

  it('opens order history and returns to the storefront', async () => {
    const user = userEvent.setup()
    installCatalogMock()
    render(<App />)

    await user.click(
      screen.getByRole('button', { name: 'Consultar meus pedidos' }),
    )
    expect(
      await screen.findByRole('heading', { name: 'Meus pedidos' }),
    ).toBeVisible()
    expect(
      screen.getByRole('heading', { name: 'Entre para ver seus pedidos' }),
    ).toBeVisible()

    await user.click(screen.getByRole('button', { name: 'Voltar à loja' }))
    expect(
      screen.getByRole('heading', { name: 'Um pouco do que você ama' }),
    ).toBeVisible()
  })

  it('opens the password reset form from an email link', async () => {
    installCatalogMock()
    window.history.replaceState(
      null,
      '',
      '/?email=customer%40example.test&token=reset-token',
    )

    render(<App />)

    expect(
      await screen.findByRole('heading', { name: 'Redefinir sua senha' }),
    ).toBeVisible()
    expect(screen.getByLabelText('E-mail')).toHaveValue('customer@example.test')
  })

  it('opens store order operations and returns to the storefront', async () => {
    const user = userEvent.setup()
    installCatalogMock()
    render(<App />)

    await user.click(
      screen.getByRole('button', { name: 'Gerenciar pedidos da loja' }),
    )
    expect(
      await screen.findByRole('heading', { name: 'Pedidos da loja' }),
    ).toBeVisible()
    expect(
      screen.getByRole('heading', { name: 'Entre para operar os pedidos' }),
    ).toBeVisible()

    await user.click(screen.getByRole('button', { name: 'Voltar à loja' }))
    expect(
      screen.getByRole('heading', { name: 'Um pouco do que você ama' }),
    ).toBeVisible()
  })
})
