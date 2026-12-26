import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { CustomerOrder } from '../../lib/api'
import { CustomerOrders } from './CustomerOrders'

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
    status: 'preparing',
    status_history: [
      {
        actor: { id: 1, name: 'Sistema' },
        created_at: '2026-12-20T14:30:00.000Z',
        from_status: null,
        id: 31,
        note: null,
        to_status: 'confirmed',
      },
      {
        actor: { id: 2, name: 'Equipe da loja' },
        created_at: '2026-12-20T14:45:00.000Z',
        from_status: 'confirmed',
        id: 32,
        note: 'Separando os produtos.',
        to_status: 'preparing',
      },
    ],
    subtotal: '13.98',
    total: '13.98',
  },
]

function installOrdersMock(
  customerOrders = orders,
  failOrders = false,
) {
  let addresses: Array<{
    id: number
    label: string | null
    recipient_name: string
    address_line1: string
    address_line2: string | null
    city: string
    state: string
    postal_code: string
    is_default: boolean
    is_active: boolean
  }> = []
  const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(String(input))
    const method = init?.method ?? 'GET'
    if (url.pathname.endsWith('/auth/login')) {
      return {
        json: async () => ({
          access_token: 'customer-token',
          expires_at: null,
          user: { email: 'customer@example.test', id: 12, name: 'Cliente Teste' },
        }),
        ok: true,
        status: 200,
      } as Response
    }

    if (url.pathname.endsWith('/auth/logout')) {
      return { json: async () => undefined, ok: true, status: 204 } as Response
    }

    if (url.pathname.endsWith('/auth/profile') && method === 'PATCH') {
      const body = JSON.parse(String(init?.body)) as { name: string }
      return {
        json: async () => ({
          data: {
            id: 12,
            name: body.name,
            email: 'customer@example.test',
            roles: [],
            permissions: [],
          },
        }),
        ok: true,
        status: 200,
      } as Response
    }

    if (/\/auth\/addresses\/\d+$/.test(url.pathname) && method === 'DELETE') {
      const addressId = Number(url.pathname.split('/').at(-1))
      addresses = addresses.filter((address) => address.id !== addressId)
      return { json: async () => undefined, ok: true, status: 204 } as Response
    }

    if (url.pathname.endsWith('/auth/addresses') && method === 'POST') {
      const body = JSON.parse(String(init?.body)) as {
        label: string | null
        recipient_name: string
        address_line1: string
        address_line2: string | null
        city: string
        state: string
        postal_code: string
        is_default: boolean
      }
      const address = { id: 301, ...body, is_active: true }
      addresses = body.is_default
        ? [address, ...addresses.map((item) => ({ ...item, is_default: false }))]
        : [address, ...addresses]
      return {
        json: async () => ({ data: address }),
        ok: true,
        status: 201,
      } as Response
    }

    if (url.pathname.endsWith('/auth/addresses') && method === 'GET') {
      return {
        json: async () => ({ data: addresses }),
        ok: true,
        status: 200,
      } as Response
    }

    if (url.pathname.endsWith('/orders')) {
      if (failOrders) {
        return {
          json: async () => ({ message: 'Order history is unavailable.' }),
          ok: false,
          status: 503,
        } as Response
      }

      const page = Number(url.searchParams.get('page') ?? '1')
      const pageSize = Number(url.searchParams.get('per_page') ?? '10')
      const start = (page - 1) * pageSize
      return {
        json: async () => ({
          data: customerOrders.slice(start, start + pageSize),
          meta: {
            current_page: page,
            last_page: Math.max(1, Math.ceil(customerOrders.length / pageSize)),
            total: customerOrders.length,
          },
        }),
        ok: true,
        status: 200,
      } as Response
    }

    throw new Error(`Unexpected request: ${url} (${init?.method ?? 'GET'})`)
  })

  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

async function login(user: ReturnType<typeof userEvent.setup>) {
  await user.type(screen.getByLabelText('E-mail'), 'customer@example.test')
  await user.type(screen.getByLabelText('Senha'), 'customer-password')
  await user.click(screen.getByRole('button', { name: 'Entrar' }))
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('customer order history', () => {
  it('loads the customer orders and displays their status timeline', async () => {
    const user = userEvent.setup()
    const fetchMock = installOrdersMock()
    render(<CustomerOrders onBack={vi.fn()} />)

    await login(user)
    const orderHeading = await screen.findByRole('heading', { name: 'Pedido #91' })
    expect(orderHeading).toBeVisible()
    expect(screen.getByText('Em preparação')).toBeVisible()
    const orderCard = orderHeading.closest('article')
    if (!orderCard) {
      throw new Error('Order card was not rendered.')
    }
    expect(orderCard).toHaveTextContent(/13,98/)

    const ordersRequest = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/orders?page=1&per_page=10'),
    )
    expect(ordersRequest).toBeDefined()
    expect(new Headers(ordersRequest?.[1]?.headers).get('Authorization')).toBe(
      'Bearer customer-token',
    )

    await user.click(
      within(orderCard).getByText('Ver itens e andamento'),
    )
    expect(within(orderCard).getByText('Banana prata')).toBeVisible()
    expect(
      within(orderCard).getByText('Separando os produtos.'),
    ).toBeVisible()
  })

  it('paginates through the customer history', async () => {
    const user = userEvent.setup()
    const manyOrders = Array.from({ length: 11 }, (_, index): CustomerOrder => ({
      ...orders[0],
      id: 100 - index,
      items: [],
      status_history: [],
    }))
    const fetchMock = installOrdersMock(manyOrders)
    render(<CustomerOrders onBack={vi.fn()} />)

    await login(user)
    expect(await screen.findByRole('heading', { name: 'Pedido #100' })).toBeVisible()
    await user.click(screen.getByRole('button', { name: 'Próxima' }))

    expect(await screen.findByRole('heading', { name: 'Pedido #90' })).toBeVisible()
    expect(
      fetchMock.mock.calls.some(([url]) =>
        String(url).endsWith('/orders?page=2&per_page=10'),
      ),
    ).toBe(true)
  })

  it('shows API errors instead of a misleading empty history', async () => {
    const user = userEvent.setup()
    installOrdersMock(orders, true)
    render(<CustomerOrders onBack={vi.fn()} />)

    await login(user)
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Order history is unavailable.',
    )
    expect(
      screen.queryByText('Você ainda não fez pedidos.'),
    ).not.toBeInTheDocument()
  })

  it('opens password recovery from the customer order login', async () => {
    const user = userEvent.setup()
    installOrdersMock()
    render(<CustomerOrders onBack={vi.fn()} />)

    await user.click(screen.getByRole('button', { name: 'Esqueceu a senha?' }))

    expect(
      screen.getByRole('heading', { name: 'Recuperar senha' }),
    ).toBeVisible()
  })

  it('updates the customer name and manages a delivery address', async () => {
    const user = userEvent.setup()
    installOrdersMock([])
    render(<CustomerOrders onBack={vi.fn()} />)

    await login(user)
    await user.click(await screen.findByRole('button', { name: 'Minha conta' }))

    expect(
      await screen.findByRole('heading', { name: 'Meu perfil e endereços' }),
    ).toBeVisible()
    await user.clear(screen.getByLabelText('Nome'))
    await user.type(screen.getByLabelText('Nome'), 'Cliente Atualizado')
    await user.click(screen.getByRole('button', { name: 'Salvar nome' }))

    await user.type(screen.getByLabelText('Rótulo'), 'Casa')
    await user.type(screen.getByLabelText('Destinatário'), 'Cliente Atualizado')
    await user.type(screen.getByLabelText('Endereço'), 'Rua das Flores, 123')
    await user.type(screen.getByLabelText('Complemento'), 'Apto 10')
    await user.type(screen.getByLabelText('Cidade'), 'São Paulo')
    await user.type(screen.getByLabelText('Estado'), 'SP')
    await user.type(screen.getByLabelText('CEP'), '01000-000')
    await user.click(screen.getByRole('button', { name: 'Adicionar endereço' }))

    expect(await screen.findByText(/Casa · padrão/)).toBeVisible()
    await user.click(screen.getByRole('button', { name: 'Remover' }))
    expect(screen.queryByText(/Casa · padrão/)).not.toBeInTheDocument()
  })
})
