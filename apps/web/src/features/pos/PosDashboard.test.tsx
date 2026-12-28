import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { PosDashboard } from './PosDashboard'

function jsonResponse(payload: unknown, status = 200): Response {
  return {
    json: async () => payload,
    ok: status >= 200 && status < 300,
    status,
  } as Response
}

function installPosMock(
  saleError?: { message: string; status: number },
  failFirstSale = false,
) {
  let hasShift = false
  let saleAttempts = 0
  const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(String(input))
    const method = init?.method ?? 'GET'

    if (url.pathname.endsWith('/auth/login')) {
      return jsonResponse({
        access_token: 'pos-token',
        expires_at: null,
        user: { email: 'caixa@example.test', id: 12, name: 'Caixa Teste' },
      })
    }

    if (url.pathname.endsWith('/auth/logout')) {
      return jsonResponse(undefined, 204)
    }

    if (url.pathname.endsWith('/cash-register-shifts') && method === 'POST') {
      hasShift = true
      return jsonResponse({
        data: {
          id: 41,
          store_id: 1,
          cashier_id: 12,
          opening_cash: '100.00',
          opened_at: '2026-12-24T12:00:00Z',
          closing_cash: null,
          expected_cash: null,
          cash_difference: null,
          closed_at: null,
        },
      }, 201)
    }

    if (url.pathname.endsWith('/cash-register-shifts/current')) {
      return jsonResponse({
        data: hasShift ? {
          id: 41,
          store_id: 1,
          cashier_id: 12,
          opening_cash: '100.00',
          opened_at: '2026-12-24T12:00:00Z',
          closing_cash: null,
          expected_cash: null,
          cash_difference: null,
          closed_at: null,
        } : null,
      })
    }

    if (/\/cash-register-shifts\/41\/movements$/.test(url.pathname)) {
      return jsonResponse({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } })
    }

    if (url.pathname.endsWith('/products') || url.pathname.includes('/products?')) {
      return jsonResponse({
        data: [{
          category: { id: 1, name: 'Frutas', slug: 'frutas' },
          id: 7,
          image_url: null,
          name: 'Banana prata',
          price: '6.99',
          slug: 'banana-prata',
          unit: '1 kg',
        }],
        meta: { current_page: 1, last_page: 1, total: 1 },
      })
    }

    if (url.pathname.endsWith('/pos/sales') && method === 'POST') {
      if (saleError) return jsonResponse({ message: saleError.message }, saleError.status)
      const shouldFail = failFirstSale && saleAttempts++ === 0
      if (shouldFail) return jsonResponse({ message: 'Temporary network error.' }, 503)
      const body = JSON.parse(String(init?.body)) as {
        payment_method: string
        cash_received?: string
        items: Array<{ product_id: number; quantity: string }>
      }
      return jsonResponse({
        data: {
          id: 73,
          receipt_number: 'POS-000073',
          cash_register_shift_id: 41,
          payment_method: body.payment_method,
          currency: 'BRL',
          subtotal: '13.98',
          total: '13.98',
          cash_received: body.payment_method === 'cash' ? body.cash_received ?? null : null,
          change_due: body.payment_method === 'cash' ? '6.02' : null,
          items: [{
            id: 101,
            product_id: body.items[0].product_id,
            product_name: 'Banana prata',
            product_sku: 'BAN-0007',
            quantity: body.items[0].quantity,
            unit: '1 kg',
            unit_price: '6.99',
            line_total: '13.98',
          }],
          created_at: '2026-12-24T12:05:00Z',
        },
      }, 201)
    }

    throw new Error(`Unhandled request: ${method} ${url}`)
  })
  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('PosDashboard', () => {
  it('opens a shift and registers a cash sale', async () => {
    installPosMock()
    const user = userEvent.setup()
    render(<PosDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'caixa@example.test')
    await user.type(screen.getByLabelText('Senha'), 'password123')
    await user.click(screen.getByRole('button', { name: 'Entrar no PDV' }))

    await user.type(await screen.findByLabelText('Dinheiro inicial'), '100.00')
    await user.click(screen.getByRole('button', { name: 'Abrir' }))

    await user.click(await screen.findByRole('button', { name: 'Adicionar' }))
    await user.click(screen.getByRole('button', { name: 'Aumentar Banana prata' }))
    await user.type(screen.getByLabelText('Valor recebido'), '20.00')
    await user.click(screen.getByRole('button', { name: 'Registrar venda' }))

    expect(await screen.findByText('Venda POS-000073 registrada.')).toBeTruthy()
    expect(screen.getByText('POS-000073')).toBeTruthy()
  })

  it('reuses the same idempotency key when retrying an uncertain POS sale', async () => {
    const fetchMock = installPosMock(undefined, true)
    const user = userEvent.setup()
    render(<PosDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'caixa@example.test')
    await user.type(screen.getByLabelText('Senha'), 'password123')
    await user.click(screen.getByRole('button', { name: 'Entrar no PDV' }))
    await user.type(await screen.findByLabelText('Dinheiro inicial'), '100.00')
    await user.click(screen.getByRole('button', { name: 'Abrir' }))
    await user.click(await screen.findByRole('button', { name: 'Adicionar' }))
    await user.type(screen.getByLabelText('Valor recebido'), '20.00')

    await user.click(screen.getByRole('button', { name: 'Registrar venda' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Temporary network error')
    await user.click(screen.getByRole('button', { name: 'Registrar venda' }))
    expect(await screen.findByText('Venda POS-000073 registrada.')).toBeTruthy()

    const requests = fetchMock.mock.calls.filter(([url, init]) =>
      String(url).endsWith('/pos/sales') && init?.method === 'POST',
    )
    expect(requests).toHaveLength(2)
    const firstKey = new Headers(requests[0][1]?.headers).get('Idempotency-Key')
    const retryKey = new Headers(requests[1][1]?.headers).get('Idempotency-Key')
    expect(firstKey).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i)
    expect(retryKey).toBe(firstKey)
  })

  it('shows stock conflicts returned by the API without clearing the basket', async () => {
    installPosMock({ message: 'There is not enough stock to complete this sale.', status: 409 })
    const user = userEvent.setup()
    render(<PosDashboard onBack={vi.fn()} />)

    await user.type(screen.getByLabelText('E-mail'), 'caixa@example.test')
    await user.type(screen.getByLabelText('Senha'), 'password123')
    await user.click(screen.getByRole('button', { name: 'Entrar no PDV' }))
    await user.type(await screen.findByLabelText('Dinheiro inicial'), '100.00')
    await user.click(screen.getByRole('button', { name: 'Abrir' }))

    await user.click(await screen.findByRole('button', { name: 'Adicionar' }))
    await user.type(screen.getByLabelText('Valor recebido'), '20.00')
    await user.click(screen.getByRole('button', { name: 'Registrar venda' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('There is not enough stock')
    expect(screen.getByText('1 × Banana prata')).toBeTruthy()
  })
})
