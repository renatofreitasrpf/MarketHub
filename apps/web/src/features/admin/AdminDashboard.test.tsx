import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { AdminDashboard } from './AdminDashboard'

const successfulPayloads: Record<string, unknown> = {
  '/auth/login': {
    access_token: 'test-token',
    expires_at: null,
    user: { id: 1, name: 'Gerente', email: 'manager@example.test' },
  },
  '/reports/sales?': {
    data: {
      channels: {
        online: { revenue: '100.00', transactions: 4 },
        pos: { revenue: '25.00', transactions: 2 },
      },
      daily: [{ date: '2026-12-21', revenue: '125.00', transactions: 6 }],
      totals: { revenue: '125.00', transactions: 6 },
    },
  },
  '/reports/top-products?': {
    data: {
      products: [
        {
          name: 'Banana prata',
          product_id: 7,
          quantity: '5.000',
          revenue: '25.00',
          sku: 'BAN-007',
        },
      ],
    },
  },
  '/reports/inventory': {
    data: {
      active_offer_count: 12,
      items: [
        {
          is_low_stock: true,
          low_stock_threshold: '5.000',
          on_hand: '2.000',
          product: { name: 'Leite integral', sku: 'LEI-001', unit: 'un' },
          store_product_id: 8,
        },
      ],
      low_stock_count: 1,
    },
  },
  '/inventory?per_page=50': {
    data: [
      {
        is_low_stock: true,
        low_stock_threshold: '0.000',
        on_hand: '0.000',
        price: '5.00',
        product: { id: 7, name: 'Banana prata', sku: 'BAN-007', unit: 'un' },
        store_product_id: 8,
      },
    ],
    meta: { current_page: 1, last_page: 1, total: 1 },
  },
  '/inventory/movements?per_page=20': {
    data: [
      {
        id: 12,
        store_product_id: 8,
        type: 'receipt',
        quantity_delta: '5.000',
        balance_after: '5.000',
        reference: 'TESTE-MARKETHUB-001',
        reason: null,
        user: { id: 1, name: 'Gerente' },
        created_at: '2026-12-21T12:00:00.000Z',
        product: { id: 7, sku: 'BAN-007', name: 'Banana prata', unit: 'un' },
      },
    ],
    meta: { current_page: 1, last_page: 1, total: 1 },
  },
  '/catalog/offers?per_page=50': {
    data: [
      {
        id: 3,
        product: {
          id: 7,
          category: { id: 1, name: 'Frutas', slug: 'frutas' },
          sku: 'BAN-007',
          name: 'Banana prata',
          slug: 'banana-prata',
          description: null,
          unit: 'un',
          image_url: null,
          is_active: true,
        },
        price: '5.00',
        is_active: true,
      },
    ],
    meta: { current_page: 1, last_page: 1, total: 1 },
  },
  '/admin/products?is_active=true&per_page=50': {
    data: [
      {
        id: 7,
        category: { id: 1, name: 'Frutas', slug: 'frutas' },
        sku: 'BAN-007',
        name: 'Banana prata',
        slug: 'banana-prata',
        description: null,
        unit: 'un',
        image_url: null,
        is_active: true,
      },
      {
        id: 8,
        category: { id: 2, name: 'Laticínios', slug: 'laticinios' },
        sku: 'LEI-001',
        name: 'Leite integral',
        slug: 'leite-integral',
        description: null,
        unit: 'un',
        image_url: null,
        is_active: true,
      },
    ],
    meta: { current_page: 1, last_page: 1, total: 2 },
  },
  '/activity?': {
    data: [
      {
        action: 'pos.sale.recorded',
        actor: { id: 2, name: 'Caixa' },
        created_at: '2026-12-21T12:00:00.000Z',
        id: 9,
        metadata: { payment_method: 'pix', total: '12.50' },
        subject: { id: 3, type: 'pos_sale' },
      },
    ],
  },
}

function installFetchMock(
  override?: (url: string, init?: RequestInit) => unknown | undefined,
) {
  const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = String(input)
    if (url.endsWith('/auth/logout')) {
      return {
        json: async () => undefined,
        ok: true,
        status: 204,
      } as Response
    }

    const overriddenPayload = override?.(url, init)
    const payload =
      overriddenPayload === undefined
        ? Object.entries(successfulPayloads).find(([suffix]) => url.includes(suffix))?.[1]
        : overriddenPayload

    if (payload === undefined) {
      throw new Error(`Unexpected request: ${url}`)
    }

    const status =
      typeof payload === 'object' &&
      payload !== null &&
      'message' in payload &&
      url.endsWith('/auth/login')
        ? 401
        : 200

    return {
      json: async () => payload,
      ok: status < 400,
      status,
    } as Response
  })

  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('admin dashboard', () => {
  it('signs in and shows reports, stock alerts, and recent activity', async () => {
    const user = userEvent.setup()
    const fetchMock = installFetchMock()
    render(<AdminDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'manager@example.test')
    await user.type(screen.getByLabelText('Senha'), 'example-password')
    await user.click(screen.getByRole('button', { name: 'Entrar no painel' }))

    expect((await screen.findAllByText('Banana prata')).length).toBeGreaterThan(0)
    expect(screen.getByText(/Caixa.*12,50.*pix/)).toBeVisible()
    expect(screen.getByText('Leite integral')).toBeVisible()
    expect(screen.getByText(/125,00/)).toBeVisible()
    expect(screen.getByRole('region', { name: 'Faturamento diário' })).toHaveTextContent(
      '21/12',
    )
    expect(fetchMock).toHaveBeenCalledWith(
      expect.stringContaining('/auth/login'),
      expect.objectContaining({ method: 'POST' }),
    )
    expect(window.localStorage.length).toBe(0)
    expect(window.sessionStorage.length).toBe(0)
  })

  it('sends date, channel, and cashier filters to both sales endpoints', async () => {
    const user = userEvent.setup()
    const fetchMock = installFetchMock()
    render(<AdminDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'manager@example.test')
    await user.type(screen.getByLabelText('Senha'), 'example-password')
    await user.click(screen.getByRole('button', { name: 'Entrar no painel' }))
    await screen.findAllByText('Banana prata')

    await user.selectOptions(screen.getByLabelText('Canal de venda'), 'pos')
    await user.type(screen.getByLabelText('ID do caixa (opcional)'), '42')
    fetchMock.mockClear()
    await user.click(screen.getByRole('button', { name: 'Atualizar' }))

    expect(
      fetchMock.mock.calls.some(([request]) => {
        const url = new URL(String(request))
        return (
          url.pathname.endsWith('/reports/sales') &&
          url.searchParams.get('channel') === 'pos' &&
          url.searchParams.get('cashier_id') === '42'
        )
      }),
    ).toBe(true)
    expect(
      fetchMock.mock.calls.some(([request]) => {
        const url = new URL(String(request))
        return (
          url.pathname.endsWith('/reports/top-products') &&
          url.searchParams.get('cashier_id') === '42'
        )
      }),
    ).toBe(true)
    expect(
      fetchMock.mock.calls
        .filter(([request]) => String(request).includes('/reports/'))
        .every(([, init]) => new Headers(init?.headers).get('Authorization') === 'Bearer test-token'),
    ).toBe(true)
  })

  it('shows API login errors instead of failing silently', async () => {
    const user = userEvent.setup()
    installFetchMock((url) =>
      url.includes('/auth/login')
        ? { message: 'The provided credentials are incorrect.' }
        : undefined,
    )
    render(<AdminDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'wrong@example.test')
    await user.type(screen.getByLabelText('Senha'), 'wrong-password')
    await user.click(screen.getByRole('button', { name: 'Entrar no painel' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'The provided credentials are incorrect.',
    )
  })

  it('opens password recovery from the employee login', async () => {
    const user = userEvent.setup()
    installFetchMock()
    render(<AdminDashboard onBack={vi.fn()} />)

    await user.click(screen.getByRole('button', { name: 'Esqueceu a senha?' }))

    expect(
      screen.getByRole('heading', { name: 'Recuperar senha' }),
    ).toBeVisible()
  })

  it('records a stock receipt through the inventory API and shows the resulting balance', async () => {
    const user = userEvent.setup()
    const fetchMock = installFetchMock((url) =>
      url.endsWith('/inventory/8/movements')
        ? {
            data: {
              balance_after: '5.000',
              product: { name: 'Banana prata', unit: 'un' },
              quantity_delta: '5.000',
            },
          }
        : undefined,
    )
    render(<AdminDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'manager@example.test')
    await user.type(screen.getByLabelText('Senha'), 'example-password')
    await user.click(screen.getByRole('button', { name: 'Entrar no painel' }))
    await screen.findByRole('option', { name: /Banana prata/ })

    await user.selectOptions(screen.getByLabelText('Produto'), '8')
    await user.type(screen.getByLabelText('Quantidade'), '5')
    await user.type(screen.getByLabelText('Referência (opcional)'), 'TESTE-MARKETHUB-001')
    fetchMock.mockClear()
    await user.click(screen.getByRole('button', { name: 'Registrar entrada' }))

    expect(await screen.findByRole('status')).toHaveTextContent(
      'Entrada registrada: 5 un de Banana prata. Saldo atual: 5 un.',
    )
    const movementRequest = fetchMock.mock.calls.find(
      ([url]) => String(url).endsWith('/inventory/8/movements'),
    )
    expect(movementRequest?.[1]?.method).toBe('POST')
    expect(new Headers(movementRequest?.[1]?.headers).get('Authorization')).toBe(
      'Bearer test-token',
    )
    expect(JSON.parse(String(movementRequest?.[1]?.body))).toEqual({
      type: 'receipt',
      quantity_delta: '5',
      reference: 'TESTE-MARKETHUB-001',
    })
  })

  it('adds and updates store catalog offers through the catalog API', async () => {
    const user = userEvent.setup()
    const fetchMock = installFetchMock((url, init) => {
      if (url.endsWith('/catalog/offers') && init?.method === 'POST') {
        return {
          id: 4,
          product: {
            id: 8,
            category: { id: 2, name: 'Laticínios', slug: 'laticinios' },
            sku: 'LEI-001',
            name: 'Leite integral',
            slug: 'leite-integral',
            description: null,
            unit: 'un',
            image_url: null,
            is_active: true,
          },
          price: '6.50',
          is_active: true,
        }
      }
      if (url.endsWith('/catalog/offers/3') && init?.method === 'PATCH') {
        return {
          id: 3,
          product: {
            id: 7,
            category: { id: 1, name: 'Frutas', slug: 'frutas' },
            sku: 'BAN-007',
            name: 'Banana prata',
            slug: 'banana-prata',
            description: null,
            unit: 'un',
            image_url: null,
            is_active: true,
          },
          price: '5.25',
          is_active: true,
        }
      }
      return undefined
    })
    render(<AdminDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'manager@example.test')
    await user.type(screen.getByLabelText('Senha'), 'example-password')
    await user.click(screen.getByRole('button', { name: 'Entrar no painel' }))
    await screen.findByText('Gestão do catálogo e ofertas')

    await user.selectOptions(screen.getByLabelText('Produto para adicionar'), '8')
    await user.type(screen.getByLabelText('Preço'), '6.50')
    await user.click(screen.getByRole('button', { name: 'Adicionar oferta' }))

    const addRequest = fetchMock.mock.calls.find(
      ([url, init]) =>
        String(url).endsWith('/catalog/offers') && init?.method === 'POST',
    )
    expect(JSON.parse(String(addRequest?.[1]?.body))).toEqual({
      product_id: 8,
      price: '6.50',
      is_active: true,
    })

    await user.clear(screen.getByLabelText('Preço de Banana prata'))
    await user.type(screen.getByLabelText('Preço de Banana prata'), '5.25')
    await user.click(screen.getByRole('button', { name: 'Salvar' }))

    const updateRequest = fetchMock.mock.calls.find(
      ([url, init]) =>
        String(url).endsWith('/catalog/offers/3') && init?.method === 'PATCH',
    )
    expect(JSON.parse(String(updateRequest?.[1]?.body))).toEqual({
      price: '5.25',
      is_active: true,
    })
  })

  it('updates low-stock thresholds and shows append-only movement history', async () => {
    const user = userEvent.setup()
    const fetchMock = installFetchMock((url) =>
      url.endsWith('/inventory/8/threshold')
        ? {
            data: {
              is_low_stock: true,
              low_stock_threshold: '3.000',
              on_hand: '5.000',
              price: '5.00',
              product: { id: 7, name: 'Banana prata', sku: 'BAN-007', unit: 'un' },
              store_product_id: 8,
            },
          }
        : undefined,
    )
    render(<AdminDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'manager@example.test')
    await user.type(screen.getByLabelText('Senha'), 'example-password')
    await user.click(screen.getByRole('button', { name: 'Entrar no painel' }))
    await screen.findByText('Movimentações de estoque')

    expect(screen.getByText(/TESTE-MARKETHUB-001/)).toBeVisible()

    const thresholdInput = screen.getByLabelText('Limite de estoque de Banana prata')
    await user.clear(thresholdInput)
    await user.type(thresholdInput, '3')
    await user.click(screen.getByRole('button', { name: 'Salvar limite' }))

    const thresholdRequest = fetchMock.mock.calls.find(
      ([url, init]) =>
        String(url).endsWith('/inventory/8/threshold') && init?.method === 'PATCH',
    )
    expect(thresholdRequest).toBeDefined()
    expect(JSON.parse(String(thresholdRequest?.[1]?.body))).toEqual({
      low_stock_threshold: '3',
    })
  })

  it('revokes the API token when signing out', async () => {
    const user = userEvent.setup()
    const fetchMock = installFetchMock()
    render(<AdminDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'manager@example.test')
    await user.type(screen.getByLabelText('Senha'), 'example-password')
    await user.click(screen.getByRole('button', { name: 'Entrar no painel' }))
    await screen.findAllByText('Banana prata')
    await user.click(screen.getByRole('button', { name: 'Sair' }))

    await waitFor(() => {
      expect(
        fetchMock.mock.calls.some(
          ([request, init]) =>
            String(request).endsWith('/auth/logout') &&
            init?.method === 'POST' &&
            new Headers(init.headers).get('Authorization') === 'Bearer test-token',
        ),
      ).toBe(true)
    })
    expect(screen.getByRole('heading', { name: 'Acesse sua conta de funcionário' })).toBeVisible()
  })
})
