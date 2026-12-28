import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { CustomerAddress } from '../../lib/api'
import type { CartEntry } from '../catalog/products'
import { OnlineCheckout } from './OnlineCheckout'

const entries: CartEntry[] = [
  {
    product: {
      backgroundColor: '#f2f1df',
      category: 'Frutas e verduras',
      emoji: '🍌',
      id: '7',
      imageUrl: null,
      name: 'Banana prata',
      price: 6.99,
      unit: '1 kg',
    },
    quantity: 2,
  },
]

function installCheckoutMock(
  failOrder = false,
  addresses: CustomerAddress[] = [],
  failFirstOrder = false,
) {
  let orderAttempts = 0
  const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(String(input))
    if (url.pathname.endsWith('/auth/login') || url.pathname.endsWith('/auth/register')) {
      return {
        json: async () => ({
          access_token: 'customer-token',
          expires_at: null,
          user: { email: 'customer@example.test', id: 12, name: 'Cliente Teste' },
        }),
        ok: true,
        status: url.pathname.endsWith('/auth/register') ? 201 : 200,
      } as Response
    }

    if (url.pathname.endsWith('/auth/addresses')) {
      return {
        json: async () => ({ data: addresses }),
        ok: true,
        status: 200,
      } as Response
    }

    if (url.pathname.endsWith('/orders')) {
      const shouldFail = failOrder || (failFirstOrder && orderAttempts++ === 0)
      const requestBody = JSON.parse(String(init?.body)) as {
        coupon_code?: string
        fulfillment_method?: 'delivery' | 'pickup'
      }
      return {
        json: async () =>
          shouldFail
            ? { message: 'There is not enough stock to complete this order.' }
            : {
                data: {
                  coupon_code: requestBody.coupon_code ?? null,
                  coupon_minimum_amount:
                    requestBody.coupon_code ? '50.00' : null,
                  coupon_percent: requestBody.coupon_code ? 10 : null,
                  delivery_fee: '0.00',
                  discount_amount: requestBody.coupon_code ? '1.40' : null,
                  fulfillment_method: requestBody.fulfillment_method ?? 'pickup',
                  id: 42,
                  payment_method: 'simulated',
                  payment_status: 'paid',
                  status: 'confirmed',
                  subtotal: '13.98',
                  total: requestBody.coupon_code ? '12.58' : '13.98',
                },
              },
        ok: !shouldFail,
        status: shouldFail ? 409 : 201,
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
  await user.click(screen.getByRole('button', { name: 'Entrar e continuar' }))
  await screen.findByRole('heading', { name: 'Entrega ou retirada' })
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('online checkout', () => {
  it('submits product IDs and quantities without client-supplied prices', async () => {
    const user = userEvent.setup()
    const onComplete = vi.fn()
    const fetchMock = installCheckoutMock()
    render(
      <OnlineCheckout
        entries={entries}
        onBack={vi.fn()}
        onComplete={onComplete}
        onContinueShopping={vi.fn()}
      />,
    )

    await login(user)
    await user.click(screen.getByRole('button', { name: 'Confirmar pedido' }))

    expect(await screen.findByRole('heading', { name: /Obrigado, Cliente Teste/ })).toBeVisible()
    expect(onComplete).toHaveBeenCalledOnce()

    const [orderUrl, orderInit] = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/stores/mercado-central/orders'),
    ) ?? []
    expect(orderUrl).toBeDefined()
    expect(orderInit?.method).toBe('POST')
    expect(new Headers(orderInit?.headers).get('Authorization')).toBe(
      'Bearer customer-token',
    )
    const body = JSON.parse(String(orderInit?.body)) as Record<string, unknown>
    expect(body).toEqual({
      fulfillment_method: 'pickup',
      items: [{ product_id: 7, quantity: '2' }],
    })
    expect(body).not.toHaveProperty('price')
    expect(body).not.toHaveProperty('total')
  })

  it('reuses the same idempotency key when retrying an uncertain checkout request', async () => {
    const user = userEvent.setup()
    const fetchMock = installCheckoutMock(false, [], true)
    render(
      <OnlineCheckout
        entries={entries}
        onBack={vi.fn()}
        onComplete={vi.fn()}
        onContinueShopping={vi.fn()}
      />,
    )

    await login(user)
    await user.click(screen.getByRole('button', { name: 'Confirmar pedido' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('not enough stock')
    await user.click(screen.getByRole('button', { name: 'Confirmar pedido' }))
    expect(await screen.findByRole('heading', { name: /Obrigado, Cliente Teste/ })).toBeVisible()

    const requests = fetchMock.mock.calls.filter(([url]) =>
      String(url).endsWith('/stores/mercado-central/orders'),
    )
    expect(requests).toHaveLength(2)
    const firstKey = new Headers(requests[0][1]?.headers).get('Idempotency-Key')
    const retryKey = new Headers(requests[1][1]?.headers).get('Idempotency-Key')
    expect(firstKey).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i)
    expect(retryKey).toBe(firstKey)
  })

  it('registers a customer and sends the delivery address', async () => {
    const user = userEvent.setup()
    const fetchMock = installCheckoutMock()
    render(
      <OnlineCheckout
        entries={entries}
        onBack={vi.fn()}
        onComplete={vi.fn()}
        onContinueShopping={vi.fn()}
      />,
    )

    await user.click(screen.getByRole('button', { name: 'Criar conta' }))
    await user.type(screen.getByLabelText('Nome completo'), 'Cliente Teste')
    await user.type(screen.getByLabelText('E-mail'), 'customer@example.test')
    await user.type(screen.getByLabelText('Senha'), 'StrongCustomerPassword2026')
    await user.type(
      screen.getByLabelText('Confirme a senha'),
      'StrongCustomerPassword2026',
    )
    await user.click(
      screen.getByRole('button', { name: 'Criar conta e continuar' }),
    )
    await screen.findByRole('heading', { name: 'Entrega ou retirada' })

    await user.click(
      screen.getByRole('radio', { name: /Receber em casa/ }),
    )
    await user.type(
      screen.getByLabelText('Endereço de entrega'),
      'Rua das Flores, 123, Centro',
    )
    await user.click(screen.getByRole('button', { name: 'Confirmar pedido' }))

    expect(await screen.findByRole('heading', { name: /Obrigado, Cliente Teste/ })).toBeVisible()
    const registration = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/auth/register'),
    )
    const registrationBody = JSON.parse(String(registration?.[1]?.body)) as Record<
      string,
      unknown
    >
    expect(registrationBody.password_confirmation).toBe(
      'StrongCustomerPassword2026',
    )
    expect(registrationBody).not.toHaveProperty('roles')

    const order = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/stores/mercado-central/orders'),
    )
    const orderBody = JSON.parse(String(order?.[1]?.body)) as Record<
      string,
      unknown
    >
    expect(orderBody).toMatchObject({
      delivery_address: 'Rua das Flores, 123, Centro',
      fulfillment_method: 'delivery',
    })

    expect(screen.getByText(/Entrega/)).toBeVisible()
  })

  it('uses a saved default address for delivery', async () => {
    const user = userEvent.setup()
    const fetchMock = installCheckoutMock(false, [
      {
        id: 3,
        label: 'Casa',
        recipient_name: 'Cliente Teste',
        address_line1: 'Rua das Flores, 123',
        address_line2: 'Apto 10',
        city: 'São Paulo',
        state: 'SP',
        postal_code: '01000-000',
        is_default: true,
        is_active: true,
      },
    ])
    render(
      <OnlineCheckout
        entries={entries}
        onBack={vi.fn()}
        onComplete={vi.fn()}
        onContinueShopping={vi.fn()}
      />,
    )

    await login(user)
    await user.click(
      screen.getByRole('radio', { name: /Receber em casa/ }),
    )
    await user.selectOptions(
      await screen.findByLabelText('Endereço salvo'),
      '3',
    )
    await user.click(screen.getByRole('button', { name: 'Confirmar pedido' }))

    expect(
      await screen.findByRole('heading', { name: /Obrigado, Cliente Teste/ }),
    ).toBeVisible()

    const order = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/stores/mercado-central/orders'),
    )
    const orderBody = JSON.parse(String(order?.[1]?.body)) as Record<
      string,
      unknown
    >
    expect(orderBody).toMatchObject({
      delivery_address:
        'Cliente Teste, Rua das Flores, 123, Apto 10, São Paulo, SP, 01000-000',
      fulfillment_method: 'delivery',
    })
  })

  it('sends a coupon code and displays the server-confirmed discount', async () => {
    const user = userEvent.setup()
    const fetchMock = installCheckoutMock()
    render(
      <OnlineCheckout
        entries={entries}
        onBack={vi.fn()}
        onComplete={vi.fn()}
        onContinueShopping={vi.fn()}
      />,
    )

    await login(user)
    await user.type(screen.getByLabelText('Cupom de desconto'), 'MARKETHUB10')
    await user.click(screen.getByRole('button', { name: 'Confirmar pedido' }))

    expect(
      await screen.findByRole('heading', { name: /Obrigado, Cliente Teste/ }),
    ).toBeVisible()
    expect(screen.getByText(/Cupom MARKETHUB10/)).toBeVisible()
    expect(screen.getByText(/desconto de R\$ 1,40/)).toBeVisible()

    const order = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/stores/mercado-central/orders'),
    )
    const orderBody = JSON.parse(String(order?.[1]?.body)) as Record<
      string,
      unknown
    >
    expect(orderBody.coupon_code).toBe('MARKETHUB10')
  })

  it('keeps the checkout open and reports stock conflicts from the API', async () => {
    const user = userEvent.setup()
    const onComplete = vi.fn()
    installCheckoutMock(true)
    render(
      <OnlineCheckout
        entries={entries}
        onBack={vi.fn()}
        onComplete={onComplete}
        onContinueShopping={vi.fn()}
      />,
    )

    await login(user)
    await user.click(screen.getByRole('button', { name: 'Confirmar pedido' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'There is not enough stock to complete this order.',
    )
    expect(onComplete).not.toHaveBeenCalled()
    expect(
      screen.getByRole('heading', { name: 'Entrega ou retirada' }),
    ).toBeVisible()
  })

  it('opens password recovery from the customer login step', async () => {
    const user = userEvent.setup()
    installCheckoutMock()
    render(
      <OnlineCheckout
        entries={entries}
        onBack={vi.fn()}
        onComplete={vi.fn()}
        onContinueShopping={vi.fn()}
      />,
    )

    await user.click(screen.getByRole('button', { name: 'Esqueceu a senha?' }))

    expect(
      screen.getByRole('heading', { name: 'Recuperar senha' }),
    ).toBeVisible()
    expect(screen.getByRole('button', { name: 'Voltar para entrar' })).toBeVisible()
  })
})
