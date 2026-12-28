const configuredApiBaseUrl = import.meta.env.VITE_API_BASE_URL?.trim()

export const apiBaseUrl = configuredApiBaseUrl
  ? configuredApiBaseUrl.replace(/\/+$/, '')
  : import.meta.env.DEV
    ? 'http://127.0.0.1:8000/api/v1'
    : ''

export const defaultStoreSlug =
  import.meta.env.VITE_STORE_SLUG?.trim() || 'mercado-central'

export const apiRequestTimeoutMs = 30_000

type RequestOptions = {
  body?: unknown
  idempotencyKey?: string
  method?: 'GET' | 'POST' | 'PATCH' | 'DELETE'
  token?: string
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function errorMessage(payload: unknown, status: number): string {
  if (isRecord(payload)) {
    if (typeof payload.message === 'string') {
      return payload.message
    }

    if (isRecord(payload.errors)) {
      const messages = Object.values(payload.errors)
        .flatMap((value) => (Array.isArray(value) ? value : [value]))
        .filter((value): value is string => typeof value === 'string')

      if (messages.length > 0) {
        return messages.join(' ')
      }
    }
  }

  return `A API retornou um erro (HTTP ${status}).`
}

export async function requestJson<T>(
  path: string,
  options: RequestOptions = {},
): Promise<T> {
  if (!apiBaseUrl) {
    throw new Error(
      'Configure VITE_API_BASE_URL para conectar o painel à API do MarketHub.',
    )
  }

  const headers = new Headers({ Accept: 'application/json' })
  if (options.token) {
    headers.set('Authorization', `Bearer ${options.token}`)
  }
  if (options.idempotencyKey) {
    headers.set('Idempotency-Key', options.idempotencyKey)
  }
  if (options.body !== undefined) {
    headers.set('Content-Type', 'application/json')
  }

  const controller = new AbortController()
  const timeoutId = window.setTimeout(() => controller.abort(), apiRequestTimeoutMs)

  try {
    const response = await fetch(`${apiBaseUrl}${path}`, {
      method: options.method ?? 'GET',
      headers,
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
      signal: controller.signal,
    })

    if (response.status === 204) {
      return undefined as T
    }

    let payload: unknown
    try {
      payload = await response.json()
    } catch {
      if (controller.signal.aborted) {
        throw new Error('A API demorou mais de 30 segundos para responder. Tente novamente.')
      }

      throw new Error('A API retornou uma resposta que não é JSON válido.')
    }

    if (!response.ok) {
      throw new Error(errorMessage(payload, response.status))
    }

    return payload as T
  } catch (requestError) {
    if (controller.signal.aborted) {
      throw new Error('A API demorou mais de 30 segundos para responder. Tente novamente.')
    }

    throw requestError
  } finally {
    window.clearTimeout(timeoutId)
  }
}

export interface LoginResponse {
  access_token: string
  expires_at: string | null
  user: {
    email: string
    id: number
    name: string
  }
}

export interface OrderResponse {
  data: {
    coupon_code: string | null
    coupon_minimum_amount: string | null
    coupon_percent: number | null
    delivery_fee: string
    discount_amount: string | null
    fulfillment_method: 'delivery' | 'pickup'
    id: number
    payment_method: string
    payment_status: string
    status: string
    subtotal: string
    total: string
  }
}

export interface CustomerOrder {
  coupon_code: string | null
  coupon_minimum_amount: string | null
  coupon_percent: number | null
  created_at: string
  currency: string
  delivery_address: string | null
  delivery_fee: string
  discount_amount: string | null
  fulfillment_method: 'delivery' | 'pickup'
  id: number
  items: Array<{
    id: number
    line_total: string
    product_id: number
    product_name: string
    product_sku: string
    quantity: string
    unit: string
    unit_price: string
  }>
  payment_method: string
  payment_status: string
  status: string
  status_history: Array<{
    actor: {
      id: number
      name: string
    }
    created_at: string
    from_status: string | null
    id: number
    note: string | null
    to_status: string
  }>
  subtotal: string
  total: string
}

export type StoreOrderSummary = Omit<CustomerOrder, 'status_history'>

export interface StoreOrderDetailResponse {
  data: CustomerOrder
}

export interface CatalogCategory {
  id: number
  name: string
  slug: string
}

export interface CatalogProduct {
  category: CatalogCategory
  id: number
  image_url: string | null
  name: string
  price: string
  slug: string
  unit: string
}

export interface ManageableProduct {
  id: number
  category: CatalogCategory
  sku: string
  name: string
  slug: string
  description: string | null
  unit: string
  image_url: string | null
  is_active: boolean
}

export interface StoreCatalogOffer {
  id: number
  product: ManageableProduct
  price: string
  is_active: boolean
}

export interface PaginatedResponse<T> {
  data: T[]
  meta: {
    current_page: number
    last_page: number
    total: number
  }
}

export interface StoreInventoryItem {
  is_low_stock: boolean
  low_stock_threshold: string
  on_hand: string
  price: string
  product: {
    id: number
    name: string
    sku: string
    unit: string
  }
  store_product_id: number
}

export interface InventoryMovementResponse {
  data: {
    id: number
    store_product_id: number
    type: 'receipt' | 'sale' | 'adjustment' | 'waste' | 'return'
    balance_after: string
    quantity_delta: string
    reference: string | null
    reason: string | null
    user: { id: number; name: string } | null
    created_at: string
    product: {
      id: number
      sku: string
      name: string
      unit: string
    }
  }
}

export interface SalesReport {
  data: {
    channels: Record<'online' | 'pos', { revenue: string; transactions: number }>
    daily: Array<{
      date: string
      revenue: string
      transactions: number
    }>
    totals: {
      revenue: string
      transactions: number
    }
  }
}

export interface TopProductsReport {
  data: {
    products: Array<{
      name: string
      product_id: number
      quantity: string
      revenue: string
      sku: string
    }>
  }
}

export interface InventoryReport {
  data: {
    active_offer_count: number
    items: Array<{
      is_low_stock: boolean
      low_stock_threshold: string
      on_hand: string
      product: {
        name: string
        sku: string
        unit: string
      }
      store_product_id: number
    }>
    low_stock_count: number
  }
}

export interface ActivityFeed {
  data: Array<{
    action: string
    actor: {
      id: number
      name: string
    }
    created_at: string
    id: number
    metadata: Record<string, unknown>
    subject: {
      id: number
      type: string
    }
  }>
}

export type PosPaymentMethod = 'cash' | 'debit_card' | 'credit_card' | 'pix'

export interface CashRegisterShiftResponse {
  data: {
    id: number
    store_id: number
    cashier_id: number
    opening_cash: string
    opened_at: string
    closing_cash: string | null
    expected_cash: string | null
    cash_difference: string | null
    closed_at: string | null
  } | null
}

export interface CashRegisterShift {
  id: number
  store_id: number
  cashier_id: number
  opening_cash: string
  opened_at: string
  closing_cash: string | null
  expected_cash: string | null
  cash_difference: string | null
  closed_at: string | null
}

export interface CashRegisterMovementResponse {
  data: {
    id: number
    cash_register_shift_id: number
    type: 'cash_in' | 'cash_out'
    amount: string
    reason: string
    reference: string | null
    actor: { id: number; name: string }
    created_at: string
  }
}

export interface PosSaleResponse {
  data: {
    id: number
    receipt_number: string
    cash_register_shift_id: number
    payment_method: PosPaymentMethod
    currency: string
    subtotal: string
    total: string
    cash_received: string | null
    change_due: string | null
    items: Array<{
      id: number
      product_id: number
      product_name: string
      product_sku: string
      quantity: string
      unit: string
      unit_price: string
      line_total: string
    }>
    created_at: string
  }
}

export interface CustomerAddress {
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
}

export interface CustomerAddressResponse {
  data: CustomerAddress
}

export interface CustomerAddressesResponse {
  data: CustomerAddress[]
}
