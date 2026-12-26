import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { CustomerOrder } from '../../lib/api'
import { StoreOrdersDashboard } from './StoreOrdersDashboard'

const orders: CustomerOrder[] = [
  {
    coupon_code: null,
    coupon_minimum_amount: null,
    coupon_percent: null,
    created_at: '2026-12-20T14:30:00.000Z',
    currency: 'BRL',
    delivery_address: null,
    delivery_fee: '0.00',
    discount_amount: null,
    fulfillment_method: 'pickup',
    id: 91,
    items: [
      {
        id: 11,
        line_total: '13.98',
        product_id: 7,
        product_name: 'Banana prata',
        product_sku: 'BAN-0007',
        quantity: '2.000',
        unit: '1 kg',
        unit_price: '6.99',
      },
    ],
    payment_method: 'simulated',
    payment_status: 'paid',
    status: 'confirmed',
    status_history: [
      {
        actor: { id: 1, name: 'Sistema' },
        created_at: '2026-12-20T14:30:00.000Z',
        from_status: null,
        id: 31,
        note: null,
        to_status: 'confirmed',
      },
    ],
    subtotal: '13.98',
    total: '13.98',
  },
]

function installStoreOrdersMock(
  initialOrders = orders,
  statusError?: { message: string; status: number },
) {
  const currentOrders = initialOrders.map((order) => ({
    ...order,
    status_history: [...order.status_history],
  }))
  const fetchMock = vi.fn(
    async (input: RequestInfo | URL, init?: RequestInit) => {
      const url = new URL(String(input))
      const method = init?.method ?? 'GET'

      if (url.pathname.endsWith('/auth/login')) {
        return {
          json: async () => ({
            access_token: 'staff-token',
            expires_at: null,
            user: { email: 'staff@example.test', id: 12, name: 'Equipe Teste' },
          }),
          ok: true,
          status: 200,
        } as Response
      }

      if (url.pathname.endsWith('/auth/logout')) {
        return { json: async () => undefined, ok: true, status: 204 } as Response
      }

      if (/\/orders\/\d+\/status$/.test(url.pathname) && method === 'PATCH') {
        if (statusError) {
          return {
            json: async () => ({ message: statusError.message }),
            ok: false,
            status: statusError.status,
          } as Response
        }

        const orderId = Number(url.pathname.split('/').at(-2))
        const order = currentOrders.find((entry) => entry.id === orderId)
        if (!order) {
          throw new Error(`Unknown order in status request: ${url}`)
        }
        const body = JSON.parse(String(init?.body)) as { status: string }
        const previousStatus = order.status
        order.status = body.status
        order.status_history.push({
          actor: { id: 12, name: 'Equipe Teste' },
          created_at: '2026-12-20T15:00:00.000Z',
          from_status: previousStatus,
          id: 32,
          note: null,
          to_status: body.status,
        })

        return {
          json: async () => ({ data: order }),
          ok: true,
          status: 200,
        } as Response
      }

      const orderDetailMatch = url.pathname.match(/\/orders\/(\d+)$/)
      if (orderDetailMatch) {
        const order = currentOrders.find(
          (entry) => entry.id === Number(orderDetailMatch[1]),
        )
        return {
          json: async () => ({ data: order }),
          ok: Boolean(order),
          status: order ? 200 : 404,
        } as Response
      }

      if (url.pathname.endsWith('/orders')) {
        const requestedStatus = url.searchParams.get('status')
        const filteredOrders = currentOrders.filter((order) =>
          requestedStatus
            ? order.status === requestedStatus
            : ['confirmed', 'preparing', 'ready'].includes(order.status),
        )
        const page = Number(url.searchParams.get('page') ?? '1')
        const pageSize = Number(url.searchParams.get('per_page') ?? '10')
        const start = (page - 1) * pageSize
        const summaries = filteredOrders.slice(start, start + pageSize).map(
          ({ status_history: _statusHistory, ...summary }) => summary,
        )
        return {
          json: async () => ({
            data: summaries,
            meta: {
              current_page: page,
              last_page: Math.max(1, Math.ceil(filteredOrders.length / pageSize)),
              total: filteredOrders.length,
            },
          }),
          ok: true,
          status: 200,
        } as Response
      }

      throw new Error(`Unexpected request: ${url} (${method})`)
    },
  )

  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

async function login(user: ReturnType<typeof userEvent.setup>) {
  const storeSlugInput = screen.getByLabelText('Identificador da loja')
  await user.clear(storeSlugInput)
  await user.type(storeSlugInput, 'mercado-central')
  await user.type(screen.getByLabelText('E-mail'), 'staff@example.test')
  await user.type(screen.getByLabelText('Senha'), 'staff-password')
  await user.click(screen.getByRole('button', { name: 'Entrar' }))
}

afterEach(() => {
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('store order operations', () => {
  it('loads the staff queue and order history without requesting reports', async () => {
    const user = userEvent.setup()
    const fetchMock = installStoreOrdersMock()
    render(<StoreOrdersDashboard onBack={vi.fn()} />)

    await login(user)
    const orderHeading = await screen.findByRole('heading', { name: 'Pedido #91' })
    expect(orderHeading).toBeVisible()
    const orderCard = orderHeading.closest('article')
    if (!orderCard) {
      throw new Error('Order card was not rendered.')
    }

    expect(within(orderCard).getByText(/Banana prata/)).toBeVisible()
    await user.click(
      within(orderCard).getByRole('button', { name: 'Ver andamento' }),
    )
    expect(await screen.findByText(/Sistema/)).toBeVisible()
    expect(await screen.findAllByText(/20\/12\/2026/)).toHaveLength(2)

    const queueRequest = fetchMock.mock.calls.find(([input]) => {
      const url = new URL(String(input))
      return url.pathname.endsWith('/orders') && url.searchParams.has('page')
    })
    expect(queueRequest).toBeDefined()
    expect(new Headers(queueRequest?.[1]?.headers).get('Authorization')).toBe(
      'Bearer staff-token',
    )
    expect(
      fetchMock.mock.calls.some(([input]) =>
        String(input).includes('/reports'),
      ),
    ).toBe(false)
  })

  it('filters the queue by order status', async () => {
    const user = userEvent.setup()
    const preparingOrder = { ...orders[0], id: 92, status: 'preparing' }
    const fetchMock = installStoreOrdersMock([...orders, preparingOrder])
    render(<StoreOrdersDashboard onBack={vi.fn()} />)

    await login(user)
    expect(await screen.findByRole('heading', { name: 'Pedido #91' })).toBeVisible()
    await user.selectOptions(screen.getByLabelText('Filtrar pedidos'), 'preparing')

    expect(await screen.findByRole('heading', { name: 'Pedido #92' })).toBeVisible()
    expect(
      screen.queryByRole('heading', { name: 'Pedido #91' }),
    ).not.toBeInTheDocument()
    expect(
      fetchMock.mock.calls.some(([input]) => {
        const url = new URL(String(input))
        return (
          url.pathname.endsWith('/orders') &&
          url.searchParams.get('status') === 'preparing'
        )
      }),
    ).toBe(true)
  })

  it('paginates through the store queue', async () => {
    const user = userEvent.setup()
    const manyOrders = Array.from({ length: 11 }, (_, index) => ({
      ...orders[0],
      id: 100 - index,
    }))
    const fetchMock = installStoreOrdersMock(manyOrders)
    render(<StoreOrdersDashboard onBack={vi.fn()} />)

    await login(user)
    expect(await screen.findByRole('heading', { name: 'Pedido #100' })).toBeVisible()
    await user.click(screen.getByRole('button', { name: 'Próxima' }))

    expect(await screen.findByRole('heading', { name: 'Pedido #90' })).toBeVisible()
    expect(
      fetchMock.mock.calls.some(([input]) => {
        const url = new URL(String(input))
        return (
          url.pathname.endsWith('/orders') &&
          url.searchParams.get('page') === '2' &&
          url.searchParams.get('per_page') === '10'
        )
      }),
    ).toBe(true)
  })

  it('updates order status and refreshes the queue from the API', async () => {
    const user = userEvent.setup()
    const fetchMock = installStoreOrdersMock()
    render(<StoreOrdersDashboard onBack={vi.fn()} />)

    await login(user)
    await screen.findByRole('heading', { name: 'Pedido #91' })
    await user.click(
      screen.getByRole('button', { name: 'Iniciar preparação' }),
    )

    expect(await screen.findByText('Pedido #91 atualizado para Em preparação.')).toBeVisible()
    const updatedCard = screen.getByRole('heading', { name: 'Pedido #91' }).closest('article')
    if (!updatedCard) {
      throw new Error('Updated order card was not rendered.')
    }
    expect(within(updatedCard).getByText('Em preparação')).toBeVisible()
    await waitFor(() => {
      expect(
        fetchMock.mock.calls.some(
          ([, init]) =>
            init?.method === 'PATCH' &&
            JSON.parse(String(init.body)).status === 'preparing',
        ),
      ).toBe(true)
    })
    const patchRequest = fetchMock.mock.calls.find(([, init]) => init?.method === 'PATCH')
    expect(new Headers(patchRequest?.[1]?.headers).get('Authorization')).toBe(
      'Bearer staff-token',
    )
  })

  it('requires confirmation before cancelling an order', async () => {
    const user = userEvent.setup()
    const fetchMock = installStoreOrdersMock()
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)
    render(<StoreOrdersDashboard onBack={vi.fn()} />)

    await login(user)
    await screen.findByRole('heading', { name: 'Pedido #91' })
    await user.click(screen.getByRole('button', { name: 'Cancelar pedido' }))

    expect(confirm).toHaveBeenCalledWith(
      'Cancelar o pedido #91? O estoque será devolvido e a ação ficará registrada.',
    )
    expect(
      fetchMock.mock.calls.some(([, init]) => init?.method === 'PATCH'),
    ).toBe(false)
  })

  it('cancels a confirmed order only after confirmation', async () => {
    const user = userEvent.setup()
    const fetchMock = installStoreOrdersMock()
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    render(<StoreOrdersDashboard onBack={vi.fn()} />)

    await login(user)
    await screen.findByRole('heading', { name: 'Pedido #91' })
    await user.click(screen.getByRole('button', { name: 'Cancelar pedido' }))

    expect(
      await screen.findByText('Pedido #91 atualizado para Cancelado.'),
    ).toBeVisible()
    expect(
      fetchMock.mock.calls.some(
        ([, init]) =>
          init?.method === 'PATCH' &&
          JSON.parse(String(init.body)).status === 'cancelled',
      ),
    ).toBe(true)
  })

  it.each([
    [403, 'Você não tem permissão para atualizar pedidos.'],
    [409, 'O pedido foi alterado por outro usuário.'],
  ])('shows API status errors (%i) without pretending the order changed', async (
    status,
    message,
  ) => {
    const user = userEvent.setup()
    installStoreOrdersMock(orders, { message, status })
    render(<StoreOrdersDashboard onBack={vi.fn()} />)

    await login(user)
    await screen.findByRole('heading', { name: 'Pedido #91' })
    await user.click(
      screen.getByRole('button', { name: 'Iniciar preparação' }),
    )

    expect(await screen.findByRole('alert')).toHaveTextContent(message)
    expect(screen.getByText('Confirmado')).toBeVisible()
    expect(
      screen.queryByText('Pedido #91 atualizado para Em preparação.'),
    ).not.toBeInTheDocument()
  })
})
