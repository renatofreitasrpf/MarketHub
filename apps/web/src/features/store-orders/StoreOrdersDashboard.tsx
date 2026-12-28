import { useEffect, useState, type FormEvent } from 'react'
import {
  ArrowLeft,
  ChevronLeft,
  ChevronRight,
  LogOut,
  RefreshCw,
} from 'lucide-react'
import {
  defaultStoreSlug,
  requestJson,
  type CustomerOrder,
  type LoginResponse,
  type PaginatedResponse,
  type StoreOrderDetailResponse,
  type StoreOrderSummary,
} from '../../lib/api'
import { SkipLink } from '../../components/SkipLink'
import {
  currencyLabel,
  dateLabel,
  quantityLabel,
  statusLabel,
} from '../orders/orderFormatting'

type StoreOrdersDashboardProps = {
  onBack: () => void
}

type StoreSession = {
  name: string
  storeSlug: string
  token: string
}

type OrderAction = {
  label: string
  status: string
}

const orderActions: Record<string, OrderAction[]> = {
  confirmed: [
    { label: 'Iniciar preparação', status: 'preparing' },
    { label: 'Cancelar pedido', status: 'cancelled' },
  ],
  preparing: [{ label: 'Marcar como pronto', status: 'ready' }],
  ready: [{ label: 'Concluir pedido', status: 'completed' }],
}

const filterOptions = [
  { label: 'Pedidos em aberto', value: '' },
  { label: 'Confirmados', value: 'confirmed' },
  { label: 'Em preparação', value: 'preparing' },
  { label: 'Prontos', value: 'ready' },
  { label: 'Concluídos', value: 'completed' },
  { label: 'Cancelados', value: 'cancelled' },
]

function storeOrdersPath(storeSlug: string): string {
  return `/stores/${encodeURIComponent(storeSlug)}/orders`
}

export function StoreOrdersDashboard({
  onBack,
}: StoreOrdersDashboardProps) {
  const [storeSlug, setStoreSlug] = useState(defaultStoreSlug)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [session, setSession] = useState<StoreSession | null>(null)
  const [orders, setOrders] = useState<StoreOrderSummary[]>([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [totalOrders, setTotalOrders] = useState(0)
  const [statusFilter, setStatusFilter] = useState('')
  const [selectedOrderId, setSelectedOrderId] = useState<number | null>(null)
  const [selectedOrder, setSelectedOrder] = useState<CustomerOrder | null>(null)
  const [refreshKey, setRefreshKey] = useState(0)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [isAuthenticating, setIsAuthenticating] = useState(false)
  const [isLoading, setIsLoading] = useState(false)
  const [isLoadingDetails, setIsLoadingDetails] = useState(false)
  const [updatingOrderId, setUpdatingOrderId] = useState<number | null>(null)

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
      if (statusFilter) {
        params.set('status', statusFilter)
      }

      try {
        const response = await requestJson<PaginatedResponse<StoreOrderSummary>>(
          `${storeOrdersPath(session.storeSlug)}?${params.toString()}`,
          { token: session.token },
        )
        if (isCurrent) {
          setOrders(response.data)
          setPage(response.meta.current_page)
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
              : 'Não foi possível carregar os pedidos da loja.',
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
  }, [page, refreshKey, session, statusFilter])

  useEffect(() => {
    if (!session || selectedOrderId === null) {
      return
    }

    let isCurrent = true
    const loadOrderDetails = async () => {
      setError('')
      setIsLoadingDetails(true)
      try {
        const response = await requestJson<StoreOrderDetailResponse>(
          `${storeOrdersPath(session.storeSlug)}/${selectedOrderId}`,
          { token: session.token },
        )
        if (isCurrent) {
          setSelectedOrder(response.data)
        }
      } catch (requestError) {
        if (isCurrent) {
          setSelectedOrder(null)
          setError(
            requestError instanceof Error
              ? requestError.message
              : 'Não foi possível carregar o andamento do pedido.',
          )
        }
      } finally {
        if (isCurrent) {
          setIsLoadingDetails(false)
        }
      }
    }

    void loadOrderDetails()
    return () => {
      isCurrent = false
    }
  }, [selectedOrderId, session])

  const handleLogin = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setIsAuthenticating(true)

    try {
      const result = await requestJson<LoginResponse>('/auth/login', {
        method: 'POST',
        body: { email, password, device_name: 'markethub-web-store-orders' },
      })
      setSession({
        name: result.user.name,
        storeSlug: storeSlug.trim(),
        token: result.access_token,
      })
      setPassword('')
      setPage(1)
      setStatusFilter('')
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível entrar na conta da loja.',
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
    setSelectedOrderId(null)
    setSelectedOrder(null)
    setTotalOrders(0)
    setLastPage(1)
    setPage(1)

    try {
      await requestJson<unknown>('/auth/logout', {
        method: 'POST',
        token: activeToken,
      })
      setError('')
    } catch {
      setError(
        'Você saiu desta tela, mas a API não confirmou a revogação do token.',
      )
    }
  }

  const handleStatusChange = async (orderId: number, status: string) => {
    if (!session) {
      return
    }

    if (
      status === 'cancelled' &&
      !window.confirm(
        `Cancelar o pedido #${orderId}? O estoque será devolvido e a ação ficará registrada.`,
      )
    ) {
      return
    }

    setError('')
    setNotice('')
    setUpdatingOrderId(orderId)
    try {
      const response = await requestJson<StoreOrderDetailResponse>(
        `${storeOrdersPath(session.storeSlug)}/${orderId}/status`,
        {
          method: 'PATCH',
          token: session.token,
          body: { status },
        },
      )
      setSelectedOrder((currentOrder) =>
        currentOrder?.id === orderId ? response.data : currentOrder,
      )
      setNotice(`Pedido #${orderId} atualizado para ${statusLabel(status)}.`)
      setRefreshKey((currentKey) => currentKey + 1)
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível atualizar o pedido.',
      )
    } finally {
      setUpdatingOrderId(null)
    }
  }

  const handleStatusFilterChange = (nextStatus: string) => {
    setStatusFilter(nextStatus)
    setPage(1)
    setNotice('')
  }

  return (
    <div className="min-h-screen bg-[#f7f8f3] text-[#18362b]">
      <SkipLink focusMainOnMount />
      <header className="border-b border-[#e7ebe4] bg-white">
        <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
          <div className="flex items-center gap-3">
            <button
              aria-label="Voltar à loja"
              className="flex size-10 items-center justify-center rounded-xl border border-[#e7ebe4] text-[#52655a] transition hover:bg-[#f7f8f3]"
              onClick={onBack}
              type="button"
            >
              <ArrowLeft aria-hidden="true" size={18} />
            </button>
            <div>
              <p className="text-xl font-bold tracking-tight">
                Market<span className="text-[#4d8c5f]">Hub</span>
              </p>
              <p className="text-[10px] font-semibold tracking-[0.16em] text-[#78877c]">
                OPERAÇÃO DE PEDIDOS
              </p>
            </div>
          </div>
          {session && (
            <div className="flex items-center gap-3">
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
            </div>
          )}
        </div>
      </header>

      <main className="mx-auto max-w-6xl px-4 py-8 sm:px-6" id="main-content" tabIndex={-1}>
        <div className="mb-6">
          <h1 className="text-3xl font-semibold tracking-tight">
            Pedidos da loja
          </h1>
          <p className="mt-2 text-sm leading-6 text-[#68796e]">
            Acompanhe a fila e atualize cada pedido conforme a operação avança.
          </p>
        </div>

        {error && (
          <div
            className="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
            role="alert"
          >
            {error}
          </div>
        )}

        {!session ? (
          <section className="max-w-lg rounded-2xl border border-[#e7ebe4] bg-white p-6 shadow-sm sm:p-8">
            <h2 className="text-xl font-semibold">Entre para operar os pedidos</h2>
            <p className="mt-2 text-sm leading-6 text-[#68796e]">
              Use uma conta de funcionário com acesso à visualização de pedidos.
            </p>
            <form className="mt-6 space-y-4" onSubmit={handleLogin}>
              <label className="block text-sm font-medium text-[#344b3d]">
                Identificador da loja
                <input
                  autoComplete="organization"
                  className="mt-1.5 w-full rounded-xl border border-[#dce4da] bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#4d8c5f] focus:ring-2 focus:ring-[#4d8c5f]/15"
                  onChange={(event) => setStoreSlug(event.target.value)}
                  required
                  value={storeSlug}
                />
              </label>
              <label className="block text-sm font-medium text-[#344b3d]">
                E-mail
                <input
                  autoComplete="username"
                  className="mt-1.5 w-full rounded-xl border border-[#dce4da] bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#4d8c5f] focus:ring-2 focus:ring-[#4d8c5f]/15"
                  onChange={(event) => setEmail(event.target.value)}
                  required
                  type="email"
                  value={email}
                />
              </label>
              <label className="block text-sm font-medium text-[#344b3d]">
                Senha
                <input
                  autoComplete="current-password"
                  className="mt-1.5 w-full rounded-xl border border-[#dce4da] bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#4d8c5f] focus:ring-2 focus:ring-[#4d8c5f]/15"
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
                {isAuthenticating ? 'Entrando...' : 'Entrar'}
              </button>
            </form>
          </section>
        ) : (
          <>
            <section className="mb-5 flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-[#e7ebe4] bg-white p-4 shadow-sm sm:p-5">
              <label className="block text-sm font-medium text-[#344b3d]">
                Filtrar pedidos
                <select
                  className="mt-1.5 block min-w-56 rounded-xl border border-[#dce4da] bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#4d8c5f] focus:ring-2 focus:ring-[#4d8c5f]/15"
                  onChange={(event) =>
                    handleStatusFilterChange(event.target.value)
                  }
                  value={statusFilter}
                >
                  {filterOptions.map((option) => (
                    <option key={option.value || 'open'} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </select>
              </label>
              <div className="flex items-center gap-3">
                <span className="text-sm text-[#68796e]">
                  {totalOrders} {totalOrders === 1 ? 'pedido' : 'pedidos'}
                </span>
                <button
                  className="inline-flex items-center gap-2 rounded-xl border border-[#dce4da] px-3 py-2.5 text-sm font-semibold text-[#285c45] transition hover:bg-[#f7f8f3] disabled:cursor-not-allowed disabled:opacity-60"
                  disabled={isLoading}
                  onClick={() => setRefreshKey((currentKey) => currentKey + 1)}
                  type="button"
                >
                  <RefreshCw
                    aria-hidden="true"
                    className={isLoading ? 'animate-spin' : ''}
                    size={16}
                  />
                  Atualizar fila
                </button>
              </div>
            </section>

            {notice && (
              <p
                className="mb-5 rounded-xl border border-[#cfe3d0] bg-[#edf6ec] px-4 py-3 text-sm text-[#285c45]"
                role="status"
              >
                {notice}
              </p>
            )}

            {isLoading ? (
              <p className="rounded-2xl border border-[#e7ebe4] bg-white p-8 text-center text-sm text-[#68796e]">
                Carregando pedidos...
              </p>
            ) : orders.length === 0 ? (
              <p className="rounded-2xl border border-[#e7ebe4] bg-white p-8 text-center text-sm text-[#68796e]">
                Nenhum pedido encontrado para este filtro.
              </p>
            ) : (
              <div className="space-y-4">
                {orders.map((order) => {
                  const isSelected = selectedOrderId === order.id
                  const orderDetail = isSelected ? selectedOrder : null
                  const actions = orderActions[order.status] ?? []

                  return (
                    <article
                      className="rounded-2xl border border-[#e7ebe4] bg-white p-5 shadow-sm sm:p-6"
                      key={order.id}
                    >
                      <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                          <div className="flex flex-wrap items-center gap-2">
                            <h2 className="text-lg font-semibold">
                              Pedido #{order.id}
                            </h2>
                            <span className="rounded-full bg-[#edf4eb] px-2.5 py-1 text-xs font-semibold text-[#285c45]">
                              {statusLabel(order.status)}
                            </span>
                          </div>
                          <p className="mt-1 text-sm text-[#78877c]">
                            {dateLabel(order.created_at)}
                          </p>
                        </div>
                        <div className="text-right">
                          <p className="text-xs text-[#78877c]">Total</p>
                          <p className="text-lg font-semibold">
                            {currencyLabel(order.total)}
                          </p>
                        </div>
                      </div>

                      <div className="mt-4 grid gap-3 text-sm text-[#52655a] sm:grid-cols-2">
                        <p>
                          <span className="font-semibold">Itens:</span>{' '}
                          {order.items.map((item) => item.product_name).join(', ') ||
                            'Nenhum item'}
                        </p>
                        <p>
                          <span className="font-semibold">Entrega:</span>{' '}
                          {order.fulfillment_method === 'delivery'
                            ? order.delivery_address || 'Endereço não informado'
                            : 'Retirada na loja'}
                        </p>
                        <p>
                          <span className="font-semibold">Pagamento:</span>{' '}
                          {order.payment_method} · {order.payment_status}
                        </p>
                        <p>
                          <span className="font-semibold">Subtotal:</span>{' '}
                          {currencyLabel(order.subtotal)}
                        </p>
                        {order.coupon_code && order.discount_amount && (
                          <p>
                            <span className="font-semibold">Cupom:</span>{' '}
                            {order.coupon_code} · desconto{' '}
                            {currencyLabel(order.discount_amount)}
                          </p>
                        )}
                      </div>

                      <div className="mt-5 flex flex-wrap items-center gap-2 border-t border-[#edf0eb] pt-4">
                        {actions.map((action) => (
                          <button
                            className={
                              action.status === 'cancelled'
                                ? 'rounded-xl border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-60'
                                : 'rounded-xl bg-[#1c4434] px-3 py-2 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60'
                            }
                            disabled={
                              updatingOrderId !== null ||
                              (isSelected && isLoadingDetails)
                            }
                            key={action.status}
                            onClick={() =>
                              void handleStatusChange(order.id, action.status)
                            }
                            type="button"
                          >
                            {updatingOrderId === order.id
                              ? 'Atualizando...'
                              : action.label}
                          </button>
                        ))}
                        <button
                          aria-expanded={isSelected}
                          className="rounded-xl border border-[#dce4da] px-3 py-2 text-sm font-semibold text-[#285c45] transition hover:bg-[#f7f8f3]"
                          onClick={() => {
                            setError('')
                            if (isSelected) {
                              setSelectedOrderId(null)
                              setSelectedOrder(null)
                              setIsLoadingDetails(false)
                            } else {
                              setSelectedOrder(null)
                              setSelectedOrderId(order.id)
                            }
                          }}
                          type="button"
                        >
                          {isSelected ? 'Ocultar andamento' : 'Ver andamento'}
                        </button>
                      </div>

                      {isSelected && (
                        <div className="mt-4 rounded-xl bg-[#f7f8f3] p-4">
                          <h3 className="text-sm font-semibold">
                            Itens e histórico do pedido
                          </h3>
                          {isLoadingDetails ? (
                            <p className="mt-3 text-sm text-[#68796e]">
                              Carregando detalhes...
                            </p>
                          ) : orderDetail ? (
                            <>
                              <ul className="mt-3 space-y-2 text-sm text-[#52655a]">
                                {orderDetail.items.map((item) => (
                                  <li
                                    className="flex flex-wrap justify-between gap-2"
                                    key={item.id}
                                  >
                                    <span>
                                      {item.product_name} ·{' '}
                                      {quantityLabel(item.quantity)} {item.unit}
                                    </span>
                                    <span>{currencyLabel(item.line_total)}</span>
                                  </li>
                                ))}
                              </ul>
                              <ol className="mt-4 space-y-3 border-l-2 border-[#dce7d9] pl-4">
                                {orderDetail.status_history.map((history) => (
                                  <li className="relative text-sm" key={history.id}>
                                    <span className="absolute -left-[1.33rem] top-1 size-2 rounded-full bg-[#4d8c5f]" />
                                    <p className="font-semibold text-[#344b3d]">
                                      {statusLabel(history.to_status)}
                                    </p>
                                    <p className="mt-0.5 text-xs text-[#78877c]">
                                      {history.actor.name} ·{' '}
                                      {dateLabel(history.created_at)}
                                    </p>
                                    {history.note && (
                                      <p className="mt-1 text-[#52655a]">
                                        {history.note}
                                      </p>
                                    )}
                                  </li>
                                ))}
                              </ol>
                            </>
                          ) : (
                            <p className="mt-3 text-sm text-[#68796e]">
                              Os detalhes do pedido não estão disponíveis.
                            </p>
                          )}
                        </div>
                      )}
                    </article>
                  )
                })}
              </div>
            )}

            {lastPage > 1 && (
              <nav
                aria-label="Paginação dos pedidos"
                className="mt-6 flex items-center justify-between"
              >
                <button
                  className="inline-flex items-center gap-1 rounded-xl border border-[#dce4da] px-3 py-2 text-sm font-semibold text-[#52655a] transition hover:bg-white disabled:cursor-not-allowed disabled:opacity-50"
                  disabled={page <= 1 || isLoading}
                  onClick={() => setPage((currentPage) => currentPage - 1)}
                  type="button"
                >
                  <ChevronLeft aria-hidden="true" size={16} />
                  Anterior
                </button>
                <span className="text-sm text-[#68796e]">
                  Página {page} de {lastPage}
                </span>
                <button
                  className="inline-flex items-center gap-1 rounded-xl border border-[#dce4da] px-3 py-2 text-sm font-semibold text-[#52655a] transition hover:bg-white disabled:cursor-not-allowed disabled:opacity-50"
                  disabled={page >= lastPage || isLoading}
                  onClick={() => setPage((currentPage) => currentPage + 1)}
                  type="button"
                >
                  Próxima
                  <ChevronRight aria-hidden="true" size={16} />
                </button>
              </nav>
            )}
          </>
        )}
      </main>
    </div>
  )
}
