import { useEffect, useState, type FormEvent } from 'react'
import { ArrowLeft, LogOut, PackageCheck, RefreshCw, Truck } from 'lucide-react'
import {
  currencyLabel,
  dateLabel,
  quantityLabel,
  statusLabel,
} from './orderFormatting'
import {
  requestJson,
  type CustomerOrder,
  type LoginResponse,
  type PaginatedResponse,
} from '../../lib/api'
import { PasswordRecoveryForm } from '../auth/PasswordRecovery'

type CustomerOrdersProps = {
  onBack: () => void
}

type CustomerSession = {
  name: string
  token: string
}

export function CustomerOrders({ onBack }: CustomerOrdersProps) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [session, setSession] = useState<CustomerSession | null>(null)
  const [isRecoveringPassword, setIsRecoveringPassword] = useState(false)
  const [orders, setOrders] = useState<CustomerOrder[]>([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [totalOrders, setTotalOrders] = useState(0)
  const [refreshKey, setRefreshKey] = useState(0)
  const [error, setError] = useState('')
  const [isAuthenticating, setIsAuthenticating] = useState(false)
  const [isLoading, setIsLoading] = useState(false)

  useEffect(() => {
    if (!session) {
      return
    }

    let isCurrent = true
    const loadOrders = async () => {
      setError('')
      setIsLoading(true)
      const params = new URLSearchParams({
        page: String(page),
        per_page: '10',
      })

      try {
        const response = await requestJson<PaginatedResponse<CustomerOrder>>(
          `/orders?${params.toString()}`,
          { token: session.token },
        )
        if (isCurrent) {
          setOrders(response.data)
          setLastPage(response.meta.last_page)
          setTotalOrders(response.meta.total)
        }
      } catch (requestError) {
        if (isCurrent) {
          setOrders([])
          setLastPage(1)
          setTotalOrders(0)
          setError(
            requestError instanceof Error
              ? requestError.message
              : 'Não foi possível carregar seus pedidos.',
          )
        }
      } finally {
        if (isCurrent) {
          setIsLoading(false)
        }
      }
    }

    void loadOrders()
    return () => {
      isCurrent = false
    }
  }, [page, refreshKey, session])

  const handleLogin = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setIsAuthenticating(true)

    try {
      const result = await requestJson<LoginResponse>('/auth/login', {
        method: 'POST',
        body: { email, password, device_name: 'markethub-web-orders' },
      })
      setSession({ name: result.user.name, token: result.access_token })
      setPassword('')
      setPage(1)
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível entrar na sua conta.',
      )
    } finally {
      setIsAuthenticating(false)
    }
  }

  const handleLogout = async () => {
    if (!session) {
      return
    }

    const activeToken = session.token
    setSession(null)
    setOrders([])
    setTotalOrders(0)
    setLastPage(1)
    setPage(1)

    try {
      await requestJson<unknown>('/auth/logout', {
        method: 'POST',
        token: activeToken,
      })
    } catch {
      setError(
        'Você saiu desta tela, mas a API não confirmou a revogação do token.',
      )
    }
  }

  return (
    <div className="min-h-screen bg-[#f7f8f3] text-[#18362b]">
      <header className="border-b border-[#e7ebe4] bg-white">
        <div className="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
          <div>
            <p className="text-xl font-bold tracking-tight">
              Market<span className="text-[#4d8c5f]">Hub</span>
            </p>
            <p className="text-[10px] font-semibold tracking-[0.16em] text-[#78877c]">
              MEUS PEDIDOS
            </p>
          </div>
          <div className="flex items-center gap-2">
            {session && (
              <>
                <span className="hidden text-sm font-medium text-[#68796e] sm:inline">
                  {session.name}
                </span>
                <button
                  className="inline-flex items-center gap-2 rounded-xl border border-[#e7ebe4] px-3 py-2 text-sm font-semibold text-[#52655a] transition hover:bg-[#f7f8f3]"
                  onClick={() => void handleLogout()}
                  type="button"
                >
                  <LogOut aria-hidden="true" size={16} />
                  Sair
                </button>
              </>
            )}
            <button
              className="inline-flex items-center gap-2 rounded-xl bg-[#1c4434] px-3 py-2 text-sm font-semibold text-white transition hover:bg-[#285c45]"
              onClick={onBack}
              type="button"
            >
              <ArrowLeft aria-hidden="true" size={16} />
              Voltar à loja
            </button>
          </div>
        </div>
      </header>

      <main className="mx-auto max-w-5xl px-4 py-8 sm:px-6">
        <div className="mb-7">
          <p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#4d8c5f]">
            Área do cliente
          </p>
          <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
            Meus pedidos
          </h1>
          <p className="mt-2 max-w-2xl text-sm leading-6 text-[#78877c]">
            Consulte o histórico e acompanhe cada etapa dos seus pedidos.
          </p>
        </div>

        {error && (
          <p
            className="mb-6 rounded-xl border border-[#e8b8b2] bg-[#fff4f2] px-4 py-3 text-sm text-[#8b3d34]"
            role="alert"
          >
            {error}
          </p>
        )}

        {!session ? (
          <section className="mx-auto max-w-xl rounded-3xl border border-[#e7ebe4] bg-white p-6 shadow-sm sm:p-8">
            {isRecoveringPassword ? (
              <PasswordRecoveryForm
                initialEmail={email}
                onCancel={() => setIsRecoveringPassword(false)}
              />
            ) : (
              <>
                <div className="mb-6 flex items-start gap-3">
                  <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#edf4eb] text-[#4d8c5f]">
                    <PackageCheck aria-hidden="true" size={20} />
                  </span>
                  <div>
                    <h2 className="text-lg font-semibold">Entre para ver seus pedidos</h2>
                    <p className="mt-1 text-sm leading-5 text-[#78877c]">
                      Use o e-mail e a senha da sua conta de cliente.
                    </p>
                  </div>
                </div>
                <form
                  className="space-y-4"
                  onSubmit={(event) => void handleLogin(event)}
                >
                  <label className="block text-sm font-medium text-[#52655a]">
                    E-mail
                    <input
                      autoComplete="email"
                      className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                      onChange={(event) => setEmail(event.target.value)}
                      required
                      type="email"
                      value={email}
                    />
                  </label>
                  <label className="block text-sm font-medium text-[#52655a]">
                    Senha
                    <input
                      autoComplete="current-password"
                      className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                      onChange={(event) => setPassword(event.target.value)}
                      required
                      type="password"
                      value={password}
                    />
                  </label>
                  <button
                    className="w-full rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60"
                    disabled={isAuthenticating}
                    type="submit"
                  >
                    {isAuthenticating ? 'Conectando…' : 'Entrar'}
                  </button>
                </form>
                <button
                  className="mt-4 text-sm font-semibold text-[#285c45] transition hover:text-[#1c4434]"
                  onClick={() => setIsRecoveringPassword(true)}
                  type="button"
                >
                  Esqueceu a senha?
                </button>
                <p className="mt-5 text-xs leading-5 text-[#87938a]">
                  Ainda não tem conta? Crie uma ao finalizar sua primeira compra.
                </p>
              </>
            )}
          </section>
        ) : (
          <section aria-label="Histórico de pedidos">
            <div className="mb-4 flex items-center justify-between gap-3">
              <p className="text-sm text-[#78877c]">
                {totalOrders} {totalOrders === 1 ? 'pedido' : 'pedidos'}
              </p>
              <button
                className="inline-flex items-center gap-2 rounded-xl border border-[#e0e7df] bg-white px-3 py-2 text-sm font-semibold text-[#52655a] transition hover:bg-[#f7f8f3] disabled:opacity-60"
                disabled={isLoading}
                onClick={() => setRefreshKey((key) => key + 1)}
                type="button"
              >
                <RefreshCw
                  aria-hidden="true"
                  className={isLoading ? 'animate-spin' : ''}
                  size={15}
                />
                Atualizar
              </button>
            </div>

            {isLoading ? (
              <p aria-live="polite" className="rounded-2xl bg-white py-12 text-center text-sm text-[#78877c]">
                Carregando seus pedidos…
              </p>
            ) : error ? null : orders.length > 0 ? (
              <div className="space-y-4">
                {orders.map((order) => (
                  <article
                    className="rounded-2xl border border-[#e7ebe4] bg-white p-5 shadow-sm sm:p-6"
                    key={order.id}
                  >
                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                      <div>
                        <div className="flex flex-wrap items-center gap-2">
                          <h2 className="text-lg font-semibold">
                            Pedido #{order.id}
                          </h2>
                          <span
                            className={`rounded-full px-3 py-1 text-xs font-semibold ${
                              order.status === 'cancelled'
                                ? 'bg-[#fff0ee] text-[#9b493e]'
                                : order.status === 'completed'
                                  ? 'bg-[#e8f3e7] text-[#36804c]'
                                  : 'bg-[#fbf2df] text-[#8a6823]'
                            }`}
                          >
                            {statusLabel(order.status)}
                          </span>
                        </div>
                        <p className="mt-1 text-sm text-[#78877c]">
                          {dateLabel(order.created_at)} ·{' '}
                          {order.fulfillment_method === 'delivery'
                            ? 'Entrega'
                            : 'Retirada na loja'}
                        </p>
                      </div>
                      <p className="text-lg font-bold text-[#1c4434]">
                        {currencyLabel(order.total)}
                      </p>
                    </div>

                    <details className="mt-4 border-t border-[#eef1eb] pt-3">
                      <summary className="cursor-pointer text-sm font-semibold text-[#285c45]">
                        Ver itens e andamento
                      </summary>
                      <div className="mt-4 grid gap-5 md:grid-cols-2">
                        <div>
                          <h3 className="text-xs font-semibold uppercase tracking-wide text-[#78877c]">
                            Itens
                          </h3>
                          <ul className="mt-2 divide-y divide-[#eef1eb]">
                            {order.items.map((item) => (
                              <li
                                className="flex justify-between gap-3 py-2 text-sm"
                                key={item.id}
                              >
                                <span className="text-[#52655a]">
                                  {item.product_name}
                                  <span className="ml-1 text-[#87938a]">
                                    × {quantityLabel(item.quantity)}
                                  </span>
                                </span>
                                <span className="shrink-0 font-medium">
                                  {currencyLabel(item.line_total)}
                                </span>
                              </li>
                            ))}
                          </ul>
                          {order.fulfillment_method === 'delivery' &&
                            order.delivery_address && (
                              <p className="mt-3 text-xs leading-5 text-[#78877c]">
                                Entrega em: {order.delivery_address}
                              </p>
                            )}
                          <p className="mt-3 text-xs text-[#78877c]">
                            Pagamento:{' '}
                            {order.payment_method === 'simulated'
                              ? 'simulado'
                              : order.payment_method}{' '}
                            · {order.payment_status === 'paid' ? 'pago' : order.payment_status}
                          </p>
                        </div>
                        <div>
                          <h3 className="text-xs font-semibold uppercase tracking-wide text-[#78877c]">
                            Andamento
                          </h3>
                          {order.status_history.length > 0 ? (
                            <ol className="mt-2 space-y-3">
                              {order.status_history.map((event) => (
                                <li className="flex gap-3" key={event.id}>
                                  <span className="mt-1.5 size-2 shrink-0 rounded-full bg-[#70a77a]" />
                                  <div className="min-w-0">
                                    <p className="text-sm font-semibold text-[#31483a]">
                                      {event.from_status
                                        ? `${statusLabel(event.from_status)} → `
                                        : ''}
                                      {statusLabel(event.to_status)}
                                    </p>
                                    <p className="mt-0.5 text-xs text-[#87938a]">
                                      {event.actor.name} · {dateLabel(event.created_at)}
                                    </p>
                                    {event.note && (
                                      <p className="mt-1 text-xs text-[#68796e]">
                                        {event.note}
                                      </p>
                                    )}
                                  </div>
                                </li>
                              ))}
                            </ol>
                          ) : (
                            <p className="mt-2 text-sm text-[#87938a]">
                              Nenhuma atualização registrada.
                            </p>
                          )}
                        </div>
                      </div>
                    </details>
                  </article>
                ))}
              </div>
            ) : (
              <div className="rounded-2xl border border-dashed border-[#cbd8cc] bg-white px-6 py-12 text-center">
                <Truck aria-hidden="true" className="mx-auto text-[#4d8c5f]" size={28} />
                <p className="mt-3 font-semibold">Você ainda não fez pedidos.</p>
                <p className="mt-2 text-sm text-[#78877c]">
                  Seus pedidos aparecerão aqui depois da confirmação.
                </p>
              </div>
            )}

            {!isLoading && !error && lastPage > 1 && (
              <nav
                aria-label="Paginação dos pedidos"
                className="mt-6 flex items-center justify-center gap-4"
              >
                <button
                  className="rounded-xl border border-[#e0e7df] bg-white px-4 py-2 text-sm font-semibold text-[#285c45] disabled:cursor-not-allowed disabled:opacity-50"
                  disabled={page <= 1}
                  onClick={() => setPage((current) => current - 1)}
                  type="button"
                >
                  Anterior
                </button>
                <span className="text-sm text-[#78877c]">
                  Página {page} de {lastPage}
                </span>
                <button
                  className="rounded-xl border border-[#e0e7df] bg-white px-4 py-2 text-sm font-semibold text-[#285c45] disabled:cursor-not-allowed disabled:opacity-50"
                  disabled={page >= lastPage}
                  onClick={() => setPage((current) => current + 1)}
                  type="button"
                >
                  Próxima
                </button>
              </nav>
            )}
          </section>
        )}
      </main>
    </div>
  )
}
