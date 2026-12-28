import { useEffect, useRef, useState, type FormEvent } from 'react'
import {
  ArrowLeft,
  LogOut,
  Minus,
  Plus,
  RefreshCw,
  ShoppingCart,
  Trash2,
} from 'lucide-react'
import { formatCurrency } from '../../lib/currency'
import { createIdempotencyKey } from '../../lib/idempotency'
import { SkipLink } from '../../components/SkipLink'
import {
  defaultStoreSlug,
  requestJson,
  type CashRegisterMovementResponse,
  type CashRegisterShift,
  type CashRegisterShiftResponse,
  type CatalogProduct,
  type LoginResponse,
  type PaginatedResponse,
  type PosPaymentMethod,
  type PosSaleResponse,
} from '../../lib/api'

type PosDashboardProps = {
  onBack: () => void
}

type PosSession = {
  name: string
  storeSlug: string
  token: string
}

type CartEntry = {
  product: CatalogProduct
  quantity: number
}

const paymentLabels: Record<PosPaymentMethod, string> = {
  cash: 'Dinheiro',
  debit_card: 'Cartão de débito',
  credit_card: 'Cartão de crédito',
  pix: 'Pix',
}

function shiftsPath(storeSlug: string): string {
  return `/stores/${encodeURIComponent(storeSlug)}/cash-register-shifts`
}

export function PosDashboard({ onBack }: PosDashboardProps) {
  const [storeSlug, setStoreSlug] = useState(defaultStoreSlug)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [session, setSession] = useState<PosSession | null>(null)
  const [shift, setShift] = useState<CashRegisterShift | null>(null)
  const [products, setProducts] = useState<CatalogProduct[]>([])
  const [cart, setCart] = useState<Record<number, CartEntry>>({})
  const [paymentMethod, setPaymentMethod] = useState<PosPaymentMethod>('cash')
  const [cashReceived, setCashReceived] = useState('')
  const [openingCash, setOpeningCash] = useState('')
  const [closingCash, setClosingCash] = useState('')
  const [movementType, setMovementType] = useState<'cash_in' | 'cash_out'>('cash_in')
  const [movementAmount, setMovementAmount] = useState('')
  const [movementReason, setMovementReason] = useState('')
  const [movementReference, setMovementReference] = useState('')
  const [movements, setMovements] = useState<CashRegisterMovementResponse['data'][]>([])
  const [sale, setSale] = useState<PosSaleResponse['data'] | null>(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [isLoading, setIsLoading] = useState(false)
  const [refreshKey, setRefreshKey] = useState(0)
  const saleRequest = useRef<{ fingerprint: string; key: string } | null>(null)

  useEffect(() => {
    if (!session) return

    let isCurrent = true
    const loadPos = async () => {
      setError('')
      setIsLoading(true)
      try {
        const [shiftResponse, catalogResponse] = await Promise.all([
          requestJson<CashRegisterShiftResponse>(
            `${shiftsPath(session.storeSlug)}/current`,
            { token: session.token },
          ),
          requestJson<PaginatedResponse<CatalogProduct>>(
            `/stores/${encodeURIComponent(session.storeSlug)}/products?per_page=50`,
          ),
        ])
        if (!isCurrent) return
        setShift(shiftResponse.data)
        setProducts(catalogResponse.data)

        if (shiftResponse.data) {
          const movementResponse = await requestJson<PaginatedResponse<CashRegisterMovementResponse['data']>>(
            `${shiftsPath(session.storeSlug)}/${shiftResponse.data.id}/movements`,
            { token: session.token },
          )
          if (isCurrent) setMovements(movementResponse.data)
        } else {
          setMovements([])
        }
      } catch (requestError) {
        if (isCurrent) {
          setError(requestError instanceof Error ? requestError.message : 'Não foi possível carregar o PDV.')
        }
      } finally {
        if (isCurrent) setIsLoading(false)
      }
    }

    void loadPos()
    return () => {
      isCurrent = false
    }
  }, [refreshKey, session])

  const handleLogin = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setNotice('')
    setIsLoading(true)
    try {
      const response = await requestJson<LoginResponse>('/auth/login', {
        method: 'POST',
        body: { email: email.trim(), password, store_slug: storeSlug.trim() },
      })
      setSession({
        name: response.user.name,
        storeSlug: storeSlug.trim(),
        token: response.access_token,
      })
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Não foi possível entrar.')
    } finally {
      setIsLoading(false)
    }
  }

  const handleLogout = async () => {
    if (session) {
      try {
        await requestJson('/auth/logout', { method: 'POST', token: session.token })
      } catch {
        setError('A sessão foi encerrada neste navegador, mas a API não confirmou a revogação do token.')
      }
    }
    setSession(null)
    setShift(null)
    setCart({})
    setSale(null)
  }

  const openShift = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setNotice('')
    if (!session) return
    setIsLoading(true)
    try {
      const response = await requestJson<{ data: CashRegisterShift }>(
        shiftsPath(session.storeSlug),
        { method: 'POST', token: session.token, body: { opening_cash: openingCash } },
      )
      setShift(response.data)
      setNotice('Turno aberto.')
      setOpeningCash('')
      setRefreshKey((value) => value + 1)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Não foi possível abrir o turno.')
    } finally {
      setIsLoading(false)
    }
  }

  const setQuantity = (product: CatalogProduct, quantity: number) => {
    setCart((current) => {
      const next = { ...current }
      if (quantity <= 0) {
        delete next[product.id]
      } else {
        next[product.id] = { product, quantity }
      }
      return next
    })
  }

  const cartEntries = Object.values(cart)
  const cartTotal = cartEntries.reduce(
    (total, entry) => total + Number(entry.product.price) * entry.quantity,
    0,
  )

  const createSale = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setNotice('')
    setSale(null)
    if (!session) return

    setIsLoading(true)
    try {
      const body: Record<string, unknown> = {
        payment_method: paymentMethod,
        items: cartEntries.map(({ product, quantity }) => ({
          product_id: product.id,
          quantity: quantity.toFixed(3).replace(/0+$/, '').replace(/\.$/, ''),
        })),
      }
      if (paymentMethod === 'cash') body.cash_received = cashReceived
      const fingerprint = JSON.stringify(body)
      if (saleRequest.current?.fingerprint !== fingerprint) {
        saleRequest.current = { fingerprint, key: createIdempotencyKey() }
      }

      const response = await requestJson<PosSaleResponse>(
        `/stores/${encodeURIComponent(session.storeSlug)}/pos/sales`,
        {
          method: 'POST',
          token: session.token,
          body,
          idempotencyKey: saleRequest.current.key,
        },
      )
      setSale(response.data)
      saleRequest.current = null
      setCart({})
      setCashReceived('')
      setNotice(`Venda ${response.data.receipt_number} registrada.`)
      setRefreshKey((value) => value + 1)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Não foi possível registrar a venda.')
    } finally {
      setIsLoading(false)
    }
  }

  const recordMovement = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (!session || !shift) return
    setError('')
    setNotice('')
    setIsLoading(true)
    try {
      await requestJson<CashRegisterMovementResponse>(
        `${shiftsPath(session.storeSlug)}/${shift.id}/movements`,
        {
          method: 'POST',
          token: session.token,
          body: {
            type: movementType,
            amount: movementAmount,
            reason: movementReason,
            reference: movementReference || null,
          },
        },
      )
      setMovementAmount('')
      setMovementReason('')
      setMovementReference('')
      setNotice('Movimentação registrada.')
      setRefreshKey((value) => value + 1)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Não foi possível registrar a movimentação.')
    } finally {
      setIsLoading(false)
    }
  }

  const closeShift = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (!session || !shift) return
    setError('')
    setNotice('')
    setIsLoading(true)
    try {
      const response = await requestJson<{ data: CashRegisterShift }>(
        `${shiftsPath(session.storeSlug)}/${shift.id}/close`,
        { method: 'POST', token: session.token, body: { closing_cash: closingCash } },
      )
      setShift(response.data)
      setClosingCash('')
      setNotice(`Turno fechado. Diferença: ${formatCurrency(Number(response.data.cash_difference ?? 0))}.`)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Não foi possível fechar o turno.')
    } finally {
      setIsLoading(false)
    }
  }

  if (!session) {
    return (
      <>
      <SkipLink focusMainOnMount />
      <main className="min-h-screen bg-[#f7f8f3] px-4 py-8 text-[#18362b]" id="main-content" tabIndex={-1}>
        <section className="mx-auto max-w-md rounded-3xl border border-[#e7ebe4] bg-white p-6 shadow-sm">
          <button className="inline-flex items-center gap-2 text-sm font-semibold" onClick={onBack} type="button">
            <ArrowLeft size={16} /> Voltar
          </button>
          <h1 className="mt-6 text-2xl font-semibold">Ponto de venda</h1>
          <p className="mt-2 text-sm text-[#68796e]">Entre com uma conta autorizada para operar o caixa.</p>
          <form className="mt-6 space-y-4" onSubmit={handleLogin}>
            <label className="block text-sm font-medium">
              Loja
              <input className="mt-1 w-full rounded-xl border px-3 py-2.5" value={storeSlug} onChange={(event) => setStoreSlug(event.target.value)} required />
            </label>
            <label className="block text-sm font-medium">
              E-mail
              <input className="mt-1 w-full rounded-xl border px-3 py-2.5" type="email" value={email} onChange={(event) => setEmail(event.target.value)} required />
            </label>
            <label className="block text-sm font-medium">
              Senha
              <input className="mt-1 w-full rounded-xl border px-3 py-2.5" type="password" value={password} onChange={(event) => setPassword(event.target.value)} required />
            </label>
            {error && <p role="alert" className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}
            <button className="w-full rounded-xl bg-[#1c4434] px-4 py-3 font-semibold text-white" disabled={isLoading} type="submit">
              {isLoading ? 'Entrando...' : 'Entrar no PDV'}
            </button>
          </form>
        </section>
      </main>
      </>
    )
  }

  return (
    <>
    <SkipLink focusMainOnMount />
    <main className="min-h-screen bg-[#f7f8f3] px-4 py-6 text-[#18362b] sm:px-6" id="main-content" tabIndex={-1}>
      <div className="mx-auto max-w-7xl">
        <header className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <button className="inline-flex items-center gap-2 text-sm font-semibold" onClick={onBack} type="button"><ArrowLeft size={16} /> Vitrine</button>
            <h1 className="mt-3 text-2xl font-semibold">Ponto de venda</h1>
            <p className="text-sm text-[#68796e]">{session.name} · {session.storeSlug}</p>
          </div>
          <button className="inline-flex items-center gap-2 rounded-xl border px-3 py-2 text-sm" onClick={() => void handleLogout()} type="button"><LogOut size={16} /> Sair</button>
        </header>

        {error && <p role="alert" className="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}
        {notice && <p role="status" className="mt-4 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{notice}</p>}

        {!shift ? (
          <section className="mt-6 max-w-lg rounded-3xl border bg-white p-6 shadow-sm">
            <h2 className="text-lg font-semibold">Abrir turno</h2>
            <form className="mt-4 flex gap-3" onSubmit={openShift}>
              <label className="flex-1 text-sm font-medium">
                Dinheiro inicial
                <input aria-label="Dinheiro inicial" className="mt-1 w-full rounded-xl border px-3 py-2.5" inputMode="decimal" value={openingCash} onChange={(event) => setOpeningCash(event.target.value)} placeholder="100.00" required />
              </label>
              <button className="mt-6 rounded-xl bg-[#1c4434] px-4 font-semibold text-white" disabled={isLoading} type="submit">Abrir</button>
            </form>
          </section>
        ) : shift.closed_at ? (
          <section className="mt-6 rounded-2xl border bg-white p-6">
            <h2 className="text-lg font-semibold">Turno fechado</h2>
            <p className="mt-2 text-sm">Esperado: {formatCurrency(Number(shift.expected_cash ?? 0))} · Contado: {formatCurrency(Number(shift.closing_cash ?? 0))} · Diferença: {formatCurrency(Number(shift.cash_difference ?? 0))}</p>
            <button className="mt-4 rounded-xl border px-4 py-2 text-sm" onClick={() => setShift(null)} type="button">Novo turno</button>
          </section>
        ) : (
          <div className="mt-6 grid gap-6 lg:grid-cols-[1fr_380px]">
            <section className="rounded-3xl border bg-white p-5 shadow-sm">
              <div className="flex items-center justify-between">
                <h2 className="font-semibold">Produtos</h2>
                <button aria-label="Atualizar PDV" className="rounded-lg border p-2" onClick={() => setRefreshKey((value) => value + 1)} type="button"><RefreshCw size={16} /></button>
              </div>
              <div className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {products.map((product) => {
                  const quantity = cart[product.id]?.quantity ?? 0
                  return (
                    <article className="rounded-2xl border p-4" key={product.id}>
                      <p className="font-semibold">{product.name}</p>
                      <p className="mt-1 text-sm text-[#68796e]">{formatCurrency(Number(product.price))} · {product.unit}</p>
                      {quantity === 0 ? (
                        <button className="mt-3 inline-flex items-center gap-2 rounded-xl bg-[#eaf2e9] px-3 py-2 text-sm font-semibold" onClick={() => setQuantity(product, 1)} type="button"><Plus size={15} /> Adicionar</button>
                      ) : (
                        <div className="mt-3 flex items-center gap-3">
                          <button aria-label={`Diminuir ${product.name}`} className="rounded-lg border p-2" onClick={() => setQuantity(product, quantity - 1)} type="button"><Minus size={15} /></button>
                          <span className="font-semibold">{quantity}</span>
                          <button aria-label={`Aumentar ${product.name}`} className="rounded-lg border p-2" onClick={() => setQuantity(product, quantity + 1)} type="button"><Plus size={15} /></button>
                        </div>
                      )}
                    </article>
                  )
                })}
              </div>
            </section>

            <aside className="space-y-6">
              <form className="rounded-3xl border bg-white p-5 shadow-sm" onSubmit={createSale}>
                <div className="flex items-center gap-2"><ShoppingCart size={19} /><h2 className="font-semibold">Venda</h2></div>
                <div className="mt-4 space-y-2">
                  {cartEntries.map(({ product, quantity }) => (
                    <div className="flex items-center justify-between gap-3 text-sm" key={product.id}>
                      <span>{quantity} × {product.name}</span>
                      <button aria-label={`Remover ${product.name}`} onClick={() => setQuantity(product, 0)} type="button"><Trash2 size={15} /></button>
                    </div>
                  ))}
                  {cartEntries.length === 0 && <p className="text-sm text-[#58695c]">Nenhum produto selecionado.</p>}
                </div>
                <div className="mt-4 border-t pt-4 text-lg font-semibold">Total {formatCurrency(cartTotal)}</div>
                <label className="mt-4 block text-sm font-medium">
                  Pagamento
                  <select className="mt-1 w-full rounded-xl border px-3 py-2.5" value={paymentMethod} onChange={(event) => setPaymentMethod(event.target.value as PosPaymentMethod)}>
                    {(Object.keys(paymentLabels) as PosPaymentMethod[]).map((method) => <option key={method} value={method}>{paymentLabels[method]}</option>)}
                  </select>
                </label>
                {paymentMethod === 'cash' && (
                  <label className="mt-3 block text-sm font-medium">
                    Valor recebido
                    <input aria-label="Valor recebido" className="mt-1 w-full rounded-xl border px-3 py-2.5" inputMode="decimal" value={cashReceived} onChange={(event) => setCashReceived(event.target.value)} placeholder="0.00" />
                  </label>
                )}
                <button className="mt-4 w-full rounded-xl bg-[#1c4434] px-4 py-3 font-semibold text-white" disabled={isLoading || cartEntries.length === 0} type="submit">Registrar venda</button>
                {sale && (
                  <div className="mt-4 rounded-xl bg-[#eef5ed] p-3 text-sm">
                    <p className="font-semibold">{sale.receipt_number}</p>
                    <p>Troco: {formatCurrency(Number(sale.change_due ?? 0))}</p>
                  </div>
                )}
              </form>

              <form className="rounded-3xl border bg-white p-5 shadow-sm" onSubmit={recordMovement}>
                <h2 className="font-semibold">Movimentação de caixa</h2>
                <select aria-label="Tipo de movimentação" className="mt-3 w-full rounded-xl border px-3 py-2.5" value={movementType} onChange={(event) => setMovementType(event.target.value as 'cash_in' | 'cash_out')}>
                  <option value="cash_in">Suprimento</option>
                  <option value="cash_out">Sangria</option>
                </select>
                <input aria-label="Valor da movimentação" className="mt-3 w-full rounded-xl border px-3 py-2.5" inputMode="decimal" value={movementAmount} onChange={(event) => setMovementAmount(event.target.value)} placeholder="Valor" required />
                <input aria-label="Motivo da movimentação" className="mt-3 w-full rounded-xl border px-3 py-2.5" value={movementReason} onChange={(event) => setMovementReason(event.target.value)} placeholder="Justificativa" required />
                <input aria-label="Referência da movimentação" className="mt-3 w-full rounded-xl border px-3 py-2.5" value={movementReference} onChange={(event) => setMovementReference(event.target.value)} placeholder="Referência opcional" />
                <button className="mt-3 w-full rounded-xl border px-4 py-2.5 font-semibold" disabled={isLoading} type="submit">Registrar</button>
                {movements.length > 0 && <p className="mt-3 text-xs text-[#58695c]">{movements.length} movimentação(ões) registradas neste turno.</p>}
              </form>

              <form className="rounded-3xl border bg-white p-5 shadow-sm" onSubmit={closeShift}>
                <h2 className="font-semibold">Fechar turno</h2>
                <input aria-label="Dinheiro contado" className="mt-3 w-full rounded-xl border px-3 py-2.5" inputMode="decimal" value={closingCash} onChange={(event) => setClosingCash(event.target.value)} placeholder="Dinheiro contado" required />
                <button className="mt-3 w-full rounded-xl border border-red-200 px-4 py-2.5 font-semibold text-red-700" disabled={isLoading} type="submit">Fechar caixa</button>
              </form>
            </aside>
          </div>
        )}
      </div>
    </main>
    </>
  )
}
