import { useState, type FormEvent, type ReactNode } from 'react'
import {
  Activity,
  ArrowLeft,
  BarChart3,
  Boxes,
  CircleDollarSign,
  LogOut,
  RefreshCw,
  ShoppingBag,
  Store,
  TriangleAlert,
} from 'lucide-react'
import { formatCurrency as formatBrl } from '../../lib/currency'
import { SkipLink } from '../../components/SkipLink'
import {
  apiBaseUrl,
  defaultStoreSlug,
  requestJson,
  type ActivityFeed,
  type InventoryMovementResponse,
  type InventoryReport,
  type LoginResponse,
  type ManageableProduct,
  type PaginatedResponse,
  type SalesReport,
  type StoreCatalogOffer,
  type StoreInventoryItem,
  type TopProductsReport,
} from '../../lib/api'
import { PasswordRecoveryForm } from '../auth/PasswordRecovery'

type AdminDashboardProps = {
  onBack: () => void
}

type DashboardData = {
  activity: ActivityFeed['data']
  inventory: InventoryReport['data']
  sales: SalesReport['data']
  topProducts: TopProductsReport['data']['products']
}

type Channel = 'all' | 'online' | 'pos'

const actionLabels: Record<string, string> = {
  'employee.roles.updated': 'Papéis da equipe alterados',
  'inventory.movement.recorded': 'Estoque movimentado',
  'inventory.threshold.updated': 'Limite de estoque atualizado',
  'order.status.updated': 'Status do pedido atualizado',
  'pos.sale.recorded': 'Venda presencial registrada',
  'cash_register.shift.opened': 'Turno de caixa aberto',
  'cash_register.shift.closed': 'Turno de caixa fechado',
  'cash_register.movement.recorded': 'Movimentação de caixa registrada',
  'catalog.offer.created': 'Oferta adicionada à loja',
  'catalog.offer.updated': 'Oferta da loja atualizada',
}

function localDateValue(date: Date): string {
  const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
  return localDate.toISOString().slice(0, 10)
}

function dateInputDefaults(): { from: string; to: string } {
  const today = new Date()
  const firstDay = new Date(today.getFullYear(), today.getMonth(), 1)
  return { from: localDateValue(firstDay), to: localDateValue(today) }
}

function formatMoney(value: string): string {
  const amount = Number(value)
  return Number.isFinite(amount) ? formatBrl(amount) : '—'
}

function formatQuantity(value: string): string {
  const amount = Number(value)
  return Number.isFinite(amount)
    ? new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 3 }).format(amount)
    : value
}

function activityDetails(item: ActivityFeed['data'][number]): string {
  const metadata = item.metadata
  switch (item.action) {
    case 'employee.roles.updated': {
      const roles = metadata.new_roles
      return Array.isArray(roles) && roles.every((role) => typeof role === 'string')
        ? `Novos papéis: ${roles.join(', ') || 'nenhum'}`
        : 'Atribuição de papéis atualizada'
    }
    case 'inventory.movement.recorded':
      return `${String(metadata.quantity_delta ?? '')} · saldo ${String(metadata.balance_after ?? '')}`
    case 'inventory.threshold.updated':
      return `Novo limite: ${String(metadata.low_stock_threshold ?? '')}`
    case 'order.status.updated':
      return `${String(metadata.from_status ?? '')} → ${String(metadata.to_status ?? '')}`
    case 'pos.sale.recorded':
      return `${formatMoney(String(metadata.total ?? ''))} · ${String(metadata.payment_method ?? '')}`
    case 'cash_register.shift.opened':
      return `Abertura: ${formatMoney(String(metadata.opening_cash ?? ''))}`
    case 'cash_register.shift.closed':
      return `Diferença: ${formatMoney(String(metadata.cash_difference ?? ''))}`
    case 'cash_register.movement.recorded':
      return `${String(metadata.type ?? '')} · ${formatMoney(String(metadata.amount ?? ''))}`
    case 'catalog.offer.created':
      return `Preço inicial: ${formatMoney(String(metadata.price ?? ''))}`
    case 'catalog.offer.updated': {
      const changes = metadata.changes
      if (typeof changes === 'object' && changes !== null && 'price' in changes) {
        const priceChange = changes.price
        if (
          typeof priceChange === 'object' &&
          priceChange !== null &&
          'from' in priceChange &&
          'to' in priceChange
        ) {
          return `${formatMoney(String(priceChange.from))} → ${formatMoney(String(priceChange.to))}`
        }
      }
      return 'Dados da oferta atualizados'
    }
    default:
      return `${item.subject.type} #${item.subject.id}`
  }
}

function dateTimeLabel(value: string): string {
  const date = new Date(value)
  return Number.isNaN(date.valueOf())
    ? value
    : date.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })
}

export function AdminDashboard({ onBack }: AdminDashboardProps) {
  const defaultDates = dateInputDefaults()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [isRecoveringPassword, setIsRecoveringPassword] = useState(false)
  const [storeSlug, setStoreSlug] = useState(defaultStoreSlug)
  const [from, setFrom] = useState(defaultDates.from)
  const [to, setTo] = useState(defaultDates.to)
  const [channel, setChannel] = useState<Channel>('all')
  const [cashierId, setCashierId] = useState('')
  const [session, setSession] = useState<{ token: string; name: string } | null>(null)
  const [dashboard, setDashboard] = useState<DashboardData | null>(null)
  const [catalogOffers, setCatalogOffers] = useState<StoreCatalogOffer[]>([])
  const [manageableProducts, setManageableProducts] = useState<ManageableProduct[]>([])
  const [selectedCatalogProductId, setSelectedCatalogProductId] = useState('')
  const [offerPrice, setOfferPrice] = useState('')
  const [catalogError, setCatalogError] = useState('')
  const [catalogSuccess, setCatalogSuccess] = useState('')
  const [catalogPriceEdits, setCatalogPriceEdits] = useState<Record<number, string>>({})
  const [updatingOfferId, setUpdatingOfferId] = useState<number | null>(null)
  const [isLoadingCatalog, setIsLoadingCatalog] = useState(false)
  const [isSavingOffer, setIsSavingOffer] = useState(false)
  const [inventoryItems, setInventoryItems] = useState<StoreInventoryItem[]>([])
  const [selectedInventoryProductId, setSelectedInventoryProductId] = useState('')
  const [receiptQuantity, setReceiptQuantity] = useState('')
  const [receiptReference, setReceiptReference] = useState('')
  const [inventoryMovements, setInventoryMovements] = useState<Array<InventoryMovementResponse['data']>>([])
  const [thresholdEdits, setThresholdEdits] = useState<Record<number, string>>({})
  const [thresholdError, setThresholdError] = useState('')
  const [thresholdSuccess, setThresholdSuccess] = useState('')
  const [updatingThresholdId, setUpdatingThresholdId] = useState<number | null>(null)
  const [inventoryError, setInventoryError] = useState('')
  const [receiptError, setReceiptError] = useState('')
  const [receiptSuccess, setReceiptSuccess] = useState('')
  const [isLoadingInventory, setIsLoadingInventory] = useState(false)
  const [isRecordingReceipt, setIsRecordingReceipt] = useState(false)
  const [error, setError] = useState('')
  const [isLoading, setIsLoading] = useState(false)

  const loadDashboard = async (
    token: string,
    slug: string,
    periodFrom: string,
    periodTo: string,
    selectedChannel: Channel,
    employeeId: string,
  ) => {
    setError('')
    setDashboard(null)
    setIsLoading(true)

    try {
      const storePath = `/stores/${encodeURIComponent(slug)}`
      const reportParams = new URLSearchParams({
        from: periodFrom,
        to: periodTo,
        channel: selectedChannel,
      })
      const activityParams = new URLSearchParams({
        from: periodFrom,
        to: periodTo,
        per_page: '8',
      })

      if (selectedChannel === 'pos' && employeeId.trim()) {
        reportParams.set('cashier_id', employeeId.trim())
      }
      if (employeeId.trim()) {
        activityParams.set('actor_id', employeeId.trim())
      }

      const [sales, topProducts, inventory, activity] = await Promise.all([
        requestJson<SalesReport>(
          `${storePath}/reports/sales?${reportParams.toString()}`,
          { token },
        ),
        requestJson<TopProductsReport>(
          `${storePath}/reports/top-products?${reportParams.toString()}`,
          { token },
        ),
        requestJson<InventoryReport>(`${storePath}/reports/inventory`, { token }),
        requestJson<ActivityFeed>(
          `${storePath}/activity?${activityParams.toString()}`,
          { token },
        ),
      ])

      setDashboard({
        activity: activity.data,
        inventory: inventory.data,
        sales: sales.data,
        topProducts: topProducts.data.products,
      })
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível carregar os dados do painel.',
      )
    } finally {
      setIsLoading(false)
    }
  }

  const loadInventoryItems = async (token: string, slug: string) => {
    setInventoryError('')
    setIsLoadingInventory(true)

    try {
      const inventory = await requestJson<PaginatedResponse<StoreInventoryItem>>(
        `/stores/${encodeURIComponent(slug)}/inventory?per_page=50`,
        { token },
      )
      setInventoryItems(inventory.data)
      setThresholdEdits(
        Object.fromEntries(
          inventory.data.map((item) => [item.store_product_id, item.low_stock_threshold]),
        ),
      )
      setSelectedInventoryProductId((current) =>
        inventory.data.some((item) => String(item.store_product_id) === current)
          ? current
          : String(inventory.data[0]?.store_product_id ?? ''),
      )
    } catch (requestError) {
      setInventoryError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível carregar os produtos para movimentação.',
      )
    } finally {
      setIsLoadingInventory(false)
    }
  }

  const loadInventoryMovements = async (token: string, slug: string) => {
    try {
      const movements = await requestJson<PaginatedResponse<InventoryMovementResponse['data']>>(
        `/stores/${encodeURIComponent(slug)}/inventory/movements?per_page=20`,
        { token },
      )
      setInventoryMovements(movements.data)
    } catch (requestError) {
      setInventoryError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível carregar o histórico de estoque.',
      )
    }
  }

  const loadCatalog = async (token: string, slug: string) => {
    setCatalogError('')
    setIsLoadingCatalog(true)

    try {
      const storePath = `/stores/${encodeURIComponent(slug)}`
      const offers = await requestJson<PaginatedResponse<StoreCatalogOffer>>(
        `${storePath}/catalog/offers?per_page=50`,
        { token },
      )
      setCatalogOffers(offers.data)
      setCatalogPriceEdits(
        Object.fromEntries(offers.data.map((offer) => [offer.id, offer.price])),
      )

      try {
        const products = await requestJson<PaginatedResponse<ManageableProduct>>(
          '/admin/products?is_active=true&per_page=50',
          { token },
        )
        setManageableProducts(products.data)
        setSelectedCatalogProductId((current) => {
          const availableProduct = products.data.find(
            (product) => !offers.data.some((offer) => offer.product.id === product.id),
          )
          return products.data.some((product) => String(product.id) === current)
            ? current
            : String(availableProduct?.id ?? '')
        })
      } catch {
        setManageableProducts([])
      }
    } catch (requestError) {
      setCatalogError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível carregar o catálogo da loja.',
      )
    } finally {
      setIsLoadingCatalog(false)
    }
  }

  const handleLogin = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setIsLoading(true)

    try {
      const result = await requestJson<LoginResponse>('/auth/login', {
        method: 'POST',
        body: { email, password, device_name: 'markethub-web-admin' },
      })
      setSession({ token: result.access_token, name: result.user.name })
      setPassword('')
      await Promise.all([
        loadDashboard(
          result.access_token,
          storeSlug.trim(),
          from,
          to,
          channel,
          cashierId,
        ),
        loadCatalog(result.access_token, storeSlug.trim()),
        loadInventoryItems(result.access_token, storeSlug.trim()),
        loadInventoryMovements(result.access_token, storeSlug.trim()),
      ])
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível entrar no painel.',
      )
      setIsLoading(false)
    }
  }

  const handleFilter = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (session) {
      void loadDashboard(
        session.token,
        storeSlug.trim(),
        from,
        to,
        channel,
        cashierId,
      )
    }
  }

  const handleAddCatalogOffer = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (!session) {
      return
    }

    setCatalogError('')
    setCatalogSuccess('')
    setIsSavingOffer(true)

    try {
      await requestJson<StoreCatalogOffer>(
        `/stores/${encodeURIComponent(storeSlug.trim())}/catalog/offers`,
        {
          method: 'POST',
          token: session.token,
          body: {
            product_id: Number(selectedCatalogProductId),
            price: offerPrice.trim(),
            is_active: true,
          },
        },
      )
      setOfferPrice('')
      setCatalogSuccess('Oferta adicionada ao catálogo da loja.')
      await loadCatalog(session.token, storeSlug.trim())
    } catch (requestError) {
      setCatalogError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível adicionar a oferta.',
      )
    } finally {
      setIsSavingOffer(false)
    }
  }

  const handleUpdateCatalogOffer = async (
    offer: StoreCatalogOffer,
    isActiveOverride?: boolean,
  ) => {
    if (!session) {
      return
    }

    setCatalogError('')
    setCatalogSuccess('')
    setUpdatingOfferId(offer.id)

    try {
      await requestJson<StoreCatalogOffer>(
        `/stores/${encodeURIComponent(storeSlug.trim())}/catalog/offers/${offer.id}`,
        {
          method: 'PATCH',
          token: session.token,
          body: {
            price: catalogPriceEdits[offer.id]?.trim() || offer.price,
            is_active: isActiveOverride ?? offer.is_active,
          },
        },
      )
      setCatalogSuccess('Oferta atualizada.')
      await loadCatalog(session.token, storeSlug.trim())
    } catch (requestError) {
      setCatalogError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível atualizar a oferta.',
      )
    } finally {
      setUpdatingOfferId(null)
    }
  }

  const handleUpdateThreshold = async (item: StoreInventoryItem) => {
    if (!session) {
      return
    }

    setThresholdError('')
    setThresholdSuccess('')
    setUpdatingThresholdId(item.store_product_id)

    try {
      await requestJson<StoreInventoryItem>(
        `/stores/${encodeURIComponent(storeSlug.trim())}/inventory/${item.store_product_id}/threshold`,
        {
          method: 'PATCH',
          token: session.token,
          body: {
            low_stock_threshold:
              thresholdEdits[item.store_product_id]?.trim() || item.low_stock_threshold,
          },
        },
      )
      setThresholdSuccess(`Limite de estoque atualizado para ${item.product.name}.`)
      await Promise.all([
        loadInventoryItems(session.token, storeSlug.trim()),
        loadInventoryMovements(session.token, storeSlug.trim()),
        loadDashboard(session.token, storeSlug.trim(), from, to, channel, cashierId),
      ])
    } catch (requestError) {
      setThresholdError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível atualizar o limite de estoque.',
      )
    } finally {
      setUpdatingThresholdId(null)
    }
  }

  const handleInventoryReceipt = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (!session) {
      return
    }

    const storeProductId = Number(selectedInventoryProductId)
    if (!Number.isSafeInteger(storeProductId) || storeProductId < 1) {
      setReceiptError('Selecione um produto para registrar a entrada.')
      return
    }

    setReceiptError('')
    setReceiptSuccess('')
    setIsRecordingReceipt(true)

    try {
      const storePath = `/stores/${encodeURIComponent(storeSlug.trim())}`
      const movement = await requestJson<InventoryMovementResponse>(
        `${storePath}/inventory/${storeProductId}/movements`,
        {
          method: 'POST',
          token: session.token,
          body: {
            type: 'receipt',
            quantity_delta: receiptQuantity.trim(),
            ...(receiptReference.trim()
              ? { reference: receiptReference.trim() }
              : {}),
          },
        },
      )

      setReceiptSuccess(
        `Entrada registrada: ${formatQuantity(movement.data.quantity_delta)} ${movement.data.product.unit} de ${movement.data.product.name}. Saldo atual: ${formatQuantity(movement.data.balance_after)} ${movement.data.product.unit}.`,
      )
      setReceiptQuantity('')
      setReceiptReference('')
      await Promise.all([
        loadInventoryItems(session.token, storeSlug.trim()),
        loadDashboard(session.token, storeSlug.trim(), from, to, channel, cashierId),
      ])
    } catch (requestError) {
      setReceiptError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível registrar a entrada de estoque.',
      )
    } finally {
      setIsRecordingReceipt(false)
    }
  }

  const handleLogout = async () => {
    const activeToken = session?.token
    setSession(null)
    setDashboard(null)
    setInventoryItems([])
    setSelectedInventoryProductId('')
    setReceiptQuantity('')
    setReceiptReference('')
    setInventoryError('')
    setReceiptError('')
    setReceiptSuccess('')
    setPassword('')

    if (activeToken) {
      try {
        await requestJson<unknown>('/auth/logout', {
          method: 'POST',
          token: activeToken,
        })
      } catch {
        setError('A sessão foi encerrada neste navegador, mas a API não confirmou a revogação do token.')
      }
    }
  }

  return (
    <div className="min-h-screen bg-[#f7f8f3] text-[#18362b]">
      <SkipLink focusMainOnMount />
      <header className="border-b border-[#e7ebe4] bg-white">
        <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
          <div className="flex items-center gap-3">
            <span className="flex size-11 items-center justify-center rounded-2xl bg-[#e6f0e7] text-[#1c543c]">
              <BarChart3 aria-hidden="true" size={22} />
            </span>
            <div>
              <p className="text-xl font-bold tracking-tight">
                Market<span className="text-[#4d8c5f]">Hub</span>
              </p>
              <p className="text-[10px] font-semibold tracking-[0.16em] text-[#78877c]">
                PAINEL OPERACIONAL
              </p>
            </div>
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
              <span className="hidden sm:inline">Voltar à loja</span>
              <span className="sm:hidden">Loja</span>
            </button>
          </div>
        </div>
      </header>

      <main className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8" id="main-content" tabIndex={-1}>
        <div className="mb-7">
          <p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#4d8c5f]">
            Gestão da loja
          </p>
          <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
            Painel da loja
          </h1>
          <p className="mt-2 max-w-2xl text-sm leading-6 text-[#78877c]">
            Acompanhe vendas, produtos mais vendidos, estoque baixo e atividades da equipe.
          </p>
        </div>

        {error && (
          <div
            className="mb-6 rounded-xl border border-[#e8b8b2] bg-[#fff4f2] px-4 py-3 text-sm text-[#8b3d34]"
            role="alert"
          >
            {error}
          </div>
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
                <Store aria-hidden="true" size={20} />
              </span>
              <div>
                <h2 className="text-lg font-semibold">Acesse sua conta de funcionário</h2>
                <p className="mt-1 text-sm leading-5 text-[#78877c]">
                  Entre com uma conta que tenha permissão para visualizar relatórios.
                </p>
              </div>
            </div>
            <form className="space-y-4" onSubmit={handleLogin}>
              <label className="block text-sm font-medium text-[#52655a]">
                Loja
                <input
                  autoComplete="organization"
                  className="mt-1.5 w-full rounded-xl border border-[#dfe7df] bg-white px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                  onChange={(event) => setStoreSlug(event.target.value)}
                  required
                  value={storeSlug}
                />
              </label>
              <label className="block text-sm font-medium text-[#52655a]">
                E-mail
                <input
                  autoComplete="username"
                  className="mt-1.5 w-full rounded-xl border border-[#dfe7df] bg-white px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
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
                  className="mt-1.5 w-full rounded-xl border border-[#dfe7df] bg-white px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                  onChange={(event) => setPassword(event.target.value)}
                  required
                  type="password"
                  value={password}
                />
              </label>
              {!apiBaseUrl && (
                <p className="rounded-xl bg-[#fbf2df] px-3.5 py-3 text-sm text-[#72571f]">
                  A URL da API não foi configurada. Defina{' '}
                  <code className="font-semibold">VITE_API_BASE_URL</code> antes de iniciar.
                </p>
              )}
              <button
                className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60"
                disabled={!apiBaseUrl || isLoading}
                type="submit"
              >
                {isLoading ? 'Conectando…' : 'Entrar no painel'}
              </button>
            </form>
            <button
              className="mt-4 w-full text-sm font-semibold text-[#285c45] transition hover:text-[#1c4434]"
              onClick={() => setIsRecoveringPassword(true)}
              type="button"
            >
              Esqueceu a senha?
            </button>
            <p className="mt-5 text-xs leading-5 text-[#87938a]">
              O token de acesso fica somente na memória desta página e é removido ao sair ou fechar a aba.
            </p>
              </>
            )}
          </section>
        ) : (
          <div className="space-y-6">
            <form
              className="grid gap-3 rounded-2xl border border-[#e7ebe4] bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6 lg:items-end"
              onSubmit={handleFilter}
            >
              <label className="text-xs font-semibold text-[#68796e]">
                De
                <input
                  className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3 py-2.5 text-sm text-[#18362b]"
                  onChange={(event) => setFrom(event.target.value)}
                  required
                  type="date"
                  value={from}
                />
              </label>
              <label className="text-xs font-semibold text-[#68796e]">
                Até
                <input
                  className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3 py-2.5 text-sm text-[#18362b]"
                  onChange={(event) => setTo(event.target.value)}
                  required
                  type="date"
                  value={to}
                />
              </label>
              <label className="text-xs font-semibold text-[#68796e]">
                Canal de venda
                <select
                  className="mt-1.5 w-full rounded-xl border border-[#dfe7df] bg-white px-3 py-2.5 text-sm text-[#18362b]"
                  onChange={(event) => {
                    const selectedChannel = event.target.value as Channel
                    setChannel(selectedChannel)
                    if (selectedChannel !== 'pos') {
                      setCashierId('')
                    }
                  }}
                  value={channel}
                >
                  <option value="all">Todos</option>
                  <option value="online">Online</option>
                  <option value="pos">PDV</option>
                </select>
              </label>
              {channel === 'pos' ? (
                <label className="text-xs font-semibold text-[#68796e]">
                  ID do caixa (opcional)
                  <input
                    className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3 py-2.5 text-sm text-[#18362b]"
                    min="1"
                    onChange={(event) => setCashierId(event.target.value)}
                    placeholder="Todos"
                    type="number"
                    value={cashierId}
                  />
                </label>
              ) : (
                <div className="hidden lg:block" />
              )}
              <button
                className="inline-flex items-center justify-center gap-2 rounded-xl bg-[#eaf2e9] px-4 py-2.5 text-sm font-semibold text-[#285c45] transition hover:bg-[#dcebdd] disabled:opacity-60"
                disabled={isLoading}
                type="submit"
              >
                <RefreshCw aria-hidden="true" className={isLoading ? 'animate-spin' : ''} size={16} />
                Atualizar
              </button>
              <span className="text-xs text-[#87938a] lg:col-span-6">
                Loja: <strong className="font-semibold text-[#52655a]">{storeSlug}</strong>
              </span>
            </form>

            {isLoading && (
              <p aria-live="polite" className="py-2 text-sm text-[#68796e]">
                Carregando dados da loja…
              </p>
            )}

            {dashboard && (
              <>
                <section aria-label="Indicadores de vendas" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                  <MetricCard
                    icon={<CircleDollarSign aria-hidden="true" size={19} />}
                    label="Faturamento"
                    value={formatMoney(dashboard.sales.totals.revenue)}
                  />
                  <MetricCard
                    icon={<ShoppingBag aria-hidden="true" size={19} />}
                    label="Vendas"
                    value={dashboard.sales.totals.transactions.toLocaleString('pt-BR')}
                  />
                  <MetricCard
                    icon={<Boxes aria-hidden="true" size={19} />}
                    label="Ofertas ativas"
                    value={dashboard.inventory.active_offer_count.toLocaleString('pt-BR')}
                  />
                  <MetricCard
                    icon={<TriangleAlert aria-hidden="true" size={19} />}
                    label="Alertas de estoque"
                    value={dashboard.inventory.low_stock_count.toLocaleString('pt-BR')}
                    warning={dashboard.inventory.low_stock_count > 0}
                  />
                </section>

                <section aria-label="Vendas por canal" className="grid gap-4 sm:grid-cols-2">
                  <article className="rounded-2xl border border-[#e7ebe4] bg-white p-5 shadow-sm">
                    <p className="text-sm font-semibold text-[#52655a]">Vendas online</p>
                    <p className="mt-3 text-2xl font-bold tracking-tight text-[#1c4434]">
                      {formatMoney(dashboard.sales.channels.online.revenue)}
                    </p>
                    <p className="mt-1 text-xs text-[#87938a]">
                      {dashboard.sales.channels.online.transactions} pedidos pagos
                    </p>
                  </article>
                  <article className="rounded-2xl border border-[#e7ebe4] bg-white p-5 shadow-sm">
                    <p className="text-sm font-semibold text-[#52655a]">Vendas no PDV</p>
                    <p className="mt-3 text-2xl font-bold tracking-tight text-[#1c4434]">
                      {formatMoney(dashboard.sales.channels.pos.revenue)}
                    </p>
                    <p className="mt-1 text-xs text-[#87938a]">
                      {dashboard.sales.channels.pos.transactions} vendas registradas
                    </p>
                  </article>
                </section>

                <DailySalesChart daily={dashboard.sales.daily} />

                <section className="grid gap-6 lg:grid-cols-2">
                  <article className="overflow-hidden rounded-2xl border border-[#e7ebe4] bg-white shadow-sm">
                    <div className="flex items-center gap-2 border-b border-[#eef1eb] px-5 py-4">
                      <BarChart3 aria-hidden="true" className="text-[#4d8c5f]" size={18} />
                      <h2 className="font-semibold">Produtos mais vendidos</h2>
                    </div>
                    {dashboard.topProducts.length > 0 ? (
                      <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                          <thead className="bg-[#f8faf7] text-xs text-[#78877c]">
                            <tr>
                              <th className="px-5 py-3 font-semibold">Produto</th>
                              <th className="px-3 py-3 font-semibold">Qtd.</th>
                              <th className="px-5 py-3 text-right font-semibold">Venda</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-[#eef1eb]">
                            {dashboard.topProducts.map((product) => (
                              <tr key={`${product.product_id}-${product.name}-${product.sku}`}>
                                <td className="px-5 py-3">
                                  <span className="block font-medium text-[#31483a]">{product.name}</span>
                                  <span className="mt-0.5 block text-xs text-[#87938a]">{product.sku}</span>
                                </td>
                                <td className="px-3 py-3 text-[#52655a]">
                                  {formatQuantity(product.quantity)}
                                </td>
                                <td className="px-5 py-3 text-right font-semibold text-[#1c4434]">
                                  {formatMoney(product.revenue)}
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    ) : (
                      <EmptyState>Sem vendas de produtos neste período.</EmptyState>
                    )}
                  </article>

                  <article className="overflow-hidden rounded-2xl border border-[#e7ebe4] bg-white shadow-sm">
                    <div className="flex items-center justify-between gap-3 border-b border-[#eef1eb] px-5 py-4">
                      <div className="flex items-center gap-2">
                        <TriangleAlert aria-hidden="true" className="text-[#b48225]" size={18} />
                        <h2 className="font-semibold">Estoque baixo</h2>
                      </div>
                      <span className="rounded-full bg-[#fbf2df] px-2.5 py-1 text-xs font-semibold text-[#8a6823]">
                        {dashboard.inventory.low_stock_count}
                      </span>
                    </div>
                    {dashboard.inventory.items.length > 0 ? (
                      <ul className="divide-y divide-[#eef1eb]">
                        {dashboard.inventory.items.map((item) => (
                          <li
                            className="flex items-center justify-between gap-3 px-5 py-3.5"
                            key={item.store_product_id}
                          >
                            <div>
                              <p className="text-sm font-medium text-[#31483a]">{item.product.name}</p>
                              <p className="mt-0.5 text-xs text-[#87938a]">{item.product.sku}</p>
                            </div>
                            <p className="shrink-0 text-right text-sm font-semibold text-[#a26034]">
                              {formatQuantity(item.on_hand)} / {formatQuantity(item.low_stock_threshold)}
                              <span className="block text-[10px] font-medium text-[#87938a]">
                                em estoque / mínimo
                              </span>
                            </p>
                          </li>
                        ))}
                      </ul>
                    ) : (
                      <EmptyState>Nenhum alerta de estoque no momento.</EmptyState>
                    )}
                  </article>
                </section>

                <section
                  aria-labelledby="catalog-heading"
                  className="overflow-hidden rounded-2xl border border-[#e7ebe4] bg-white shadow-sm"
                >
                  <div className="flex items-center justify-between gap-3 border-b border-[#eef1eb] px-5 py-4">
                    <div className="flex items-center gap-2">
                      <ShoppingBag aria-hidden="true" className="text-[#4d8c5f]" size={18} />
                      <h2 className="font-semibold" id="catalog-heading">
                        Gestão do catálogo e ofertas
                      </h2>
                    </div>
                    {isLoadingCatalog && (
                      <span className="text-xs text-[#87938a]">Carregando…</span>
                    )}
                  </div>

                  {catalogError && (
                    <p className="px-5 pt-4 text-sm text-[#8b3d34]" role="alert">
                      {catalogError}
                    </p>
                  )}
                  {catalogSuccess && (
                    <p className="px-5 pt-4 text-sm font-medium text-[#285c45]" role="status">
                      {catalogSuccess}
                    </p>
                  )}

                  <div className="grid gap-5 p-5">
                    {manageableProducts.length > 0 && (
                      <form
                        className="grid gap-3 rounded-xl border border-[#eef1eb] p-4 sm:grid-cols-3 sm:items-end"
                        onSubmit={handleAddCatalogOffer}
                      >
                        <label className="text-xs font-semibold text-[#68796e]">
                          Produto para adicionar
                          <select
                            className="mt-1.5 w-full rounded-xl border border-[#dfe7df] bg-white px-3 py-2.5 text-sm text-[#18362b]"
                            onChange={(event) => setSelectedCatalogProductId(event.target.value)}
                            required
                            value={selectedCatalogProductId}
                          >
                            {manageableProducts
                              .filter(
                                (product) =>
                                  !catalogOffers.some((offer) => offer.product.id === product.id),
                              )
                              .map((product) => (
                                <option key={product.id} value={product.id}>
                                  {product.name} · {product.sku}
                                </option>
                              ))}
                          </select>
                        </label>
                        <label className="text-xs font-semibold text-[#68796e]">
                          Preço
                          <input
                            className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3 py-2.5 text-sm text-[#18362b]"
                            min="0.01"
                            onChange={(event) => setOfferPrice(event.target.value)}
                            required
                            step="0.01"
                            type="number"
                            value={offerPrice}
                          />
                        </label>
                        <button
                          className="inline-flex items-center justify-center rounded-xl bg-[#1c4434] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60"
                          disabled={isSavingOffer || !selectedCatalogProductId}
                          type="submit"
                        >
                          {isSavingOffer ? 'Adicionando…' : 'Adicionar oferta'}
                        </button>
                      </form>
                    )}

                    {catalogOffers.length > 0 ? (
                      <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                          <thead className="text-xs text-[#68796e]">
                            <tr className="border-b border-[#eef1eb]">
                              <th className="py-2 pr-4">Produto</th>
                              <th className="px-2 py-2">Preço</th>
                              <th className="px-2 py-2">Disponibilidade</th>
                              <th className="py-2 pl-4 text-right">Ações</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-[#eef1eb]">
                            {catalogOffers.map((offer) => (
                              <tr key={offer.id}>
                                <td className="py-3 pr-4 font-medium text-[#18362b]">
                                  {offer.product.name}
                                  <span className="block text-xs text-[#87938a]">
                                    {offer.product.sku}
                                  </span>
                                </td>
                                <td className="px-2 py-3">
                                  <input
                                    aria-label={`Preço de ${offer.product.name}`}
                                    className="w-28 rounded-lg border border-[#dfe7df] px-2 py-1.5"
                                    min="0.01"
                                    onChange={(event) =>
                                      setCatalogPriceEdits((current) => ({
                                        ...current,
                                        [offer.id]: event.target.value,
                                      }))
                                    }
                                    step="0.01"
                                    type="number"
                                    value={catalogPriceEdits[offer.id] ?? offer.price}
                                  />
                                </td>
                                <td className="px-2 py-3">
                                  {offer.is_active ? 'Ativa' : 'Inativa'}
                                </td>
                                <td className="py-3 pl-4">
                                  <div className="flex justify-end gap-2">
                                    <button
                                      className="rounded-lg border border-[#dfe7df] px-3 py-1.5 text-xs font-semibold text-[#285c45] disabled:opacity-60"
                                      disabled={updatingOfferId === offer.id}
                                      onClick={() => handleUpdateCatalogOffer(offer)}
                                      type="button"
                                    >
                                      Salvar
                                    </button>
                                    <button
                                      className="rounded-lg border border-[#dfe7df] px-3 py-1.5 text-xs font-semibold text-[#8b3d34] disabled:opacity-60"
                                      disabled={updatingOfferId === offer.id}
                                      onClick={() =>
                                        handleUpdateCatalogOffer(offer, !offer.is_active)
                                      }
                                      type="button"
                                    >
                                      {offer.is_active ? 'Desativar' : 'Ativar'}
                                    </button>
                                  </div>
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    ) : (
                      <EmptyState>Nenhuma oferta cadastrada para esta loja.</EmptyState>
                    )}
                  </div>
                </section>

                <section
                  aria-labelledby="inventory-management-heading"
                  className="overflow-hidden rounded-2xl border border-[#e7ebe4] bg-white shadow-sm"
                >
                  <div className="flex items-center gap-2 border-b border-[#eef1eb] px-5 py-4">
                    <Boxes aria-hidden="true" className="text-[#4d8c5f]" size={18} />
                    <h2 className="font-semibold" id="inventory-management-heading">
                      Saldo e limites de estoque
                    </h2>
                  </div>

                  {thresholdError && (
                    <p className="px-5 pt-4 text-sm text-[#8b3d34]" role="alert">
                      {thresholdError}
                    </p>
                  )}
                  {thresholdSuccess && (
                    <p className="px-5 pt-4 text-sm font-medium text-[#285c45]" role="status">
                      {thresholdSuccess}
                    </p>
                  )}

                  {inventoryItems.length > 0 ? (
                    <div className="overflow-x-auto">
                      <table className="w-full text-left text-sm">
                        <thead className="text-xs text-[#68796e]">
                          <tr className="border-b border-[#eef1eb]">
                            <th className="px-5 py-2">Produto</th>
                            <th className="px-3 py-2">Saldo</th>
                            <th className="px-3 py-2">Limite baixo</th>
                            <th className="px-5 py-2 text-right">Ação</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-[#eef1eb]">
                          {inventoryItems.map((item) => (
                            <tr key={item.store_product_id}>
                              <td className="px-5 py-3 font-medium text-[#18362b]">
                                {item.product.name}
                                <span className="block text-xs text-[#87938a]">
                                  {item.product.sku}
                                </span>
                              </td>
                              <td className="px-3 py-3">
                                {formatQuantity(item.on_hand)} {item.product.unit}
                              </td>
                              <td className="px-3 py-3">
                                <input
                                  aria-label={`Limite de estoque de ${item.product.name}`}
                                  className="w-24 rounded-lg border border-[#dfe7df] px-2 py-1.5"
                                  min="0"
                                  onChange={(event) =>
                                    setThresholdEdits((current) => ({
                                      ...current,
                                      [item.store_product_id]: event.target.value,
                                    }))
                                  }
                                  step="0.001"
                                  type="number"
                                  value={
                                    thresholdEdits[item.store_product_id] ??
                                    item.low_stock_threshold
                                  }
                                />
                              </td>
                              <td className="px-5 py-3 text-right">
                                <button
                                  className="rounded-lg border border-[#dfe7df] px-3 py-1.5 text-xs font-semibold text-[#285c45] disabled:opacity-60"
                                  disabled={updatingThresholdId === item.store_product_id}
                                  onClick={() => handleUpdateThreshold(item)}
                                  type="button"
                                >
                                  {updatingThresholdId === item.store_product_id
                                    ? 'Salvando…'
                                    : 'Salvar limite'}
                                </button>
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  ) : (
                    <EmptyState>Nenhum produto de estoque disponível.</EmptyState>
                  )}
                </section>

                <section
                  aria-labelledby="inventory-receipt-heading"
                  className="overflow-hidden rounded-2xl border border-[#e7ebe4] bg-white shadow-sm"
                >
                  <div className="flex items-center gap-2 border-b border-[#eef1eb] px-5 py-4">
                    <Boxes aria-hidden="true" className="text-[#4d8c5f]" size={18} />
                    <div>
                      <h2 className="font-semibold" id="inventory-receipt-heading">
                        Registrar entrada de estoque
                      </h2>
                      <p className="mt-1 text-xs text-[#87938a]">
                        A movimentação será registrada no histórico da equipe.
                      </p>
                    </div>
                  </div>

                  {inventoryError && (
                    <p className="px-5 pt-4 text-sm text-[#8b3d34]" role="alert">
                      {inventoryError}
                    </p>
                  )}
                  {receiptError && (
                    <p className="px-5 pt-4 text-sm text-[#8b3d34]" role="alert">
                      {receiptError}
                    </p>
                  )}
                  {receiptSuccess && (
                    <p className="px-5 pt-4 text-sm font-medium text-[#285c45]" role="status">
                      {receiptSuccess}
                    </p>
                  )}

                  <form
                    className="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-4 lg:items-end"
                    onSubmit={handleInventoryReceipt}
                  >
                    <label className="text-xs font-semibold text-[#68796e]">
                      Produto
                      <select
                        className="mt-1.5 w-full rounded-xl border border-[#dfe7df] bg-white px-3 py-2.5 text-sm text-[#18362b]"
                        disabled={isLoadingInventory || inventoryItems.length === 0}
                        onChange={(event) => setSelectedInventoryProductId(event.target.value)}
                        required
                        value={selectedInventoryProductId}
                      >
                        {inventoryItems.length === 0 && (
                          <option value="">
                            {isLoadingInventory ? 'Carregando produtos…' : 'Nenhum produto disponível'}
                          </option>
                        )}
                        {inventoryItems.map((item) => (
                          <option key={item.store_product_id} value={item.store_product_id}>
                            {item.product.name} · {item.product.sku} · {formatQuantity(item.on_hand)} {item.product.unit}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label className="text-xs font-semibold text-[#68796e]">
                      Quantidade
                      <input
                        className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3 py-2.5 text-sm text-[#18362b]"
                        min="0.001"
                        onChange={(event) => setReceiptQuantity(event.target.value)}
                        required
                        step="0.001"
                        type="number"
                        value={receiptQuantity}
                      />
                    </label>
                    <label className="text-xs font-semibold text-[#68796e]">
                      Referência (opcional)
                      <input
                        className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3 py-2.5 text-sm text-[#18362b]"
                        maxLength={128}
                        onChange={(event) => setReceiptReference(event.target.value)}
                        value={receiptReference}
                      />
                    </label>
                    <button
                      className="inline-flex items-center justify-center gap-2 rounded-xl bg-[#1c4434] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60"
                      disabled={
                        isLoading ||
                        isLoadingInventory ||
                        isRecordingReceipt ||
                        inventoryItems.length === 0
                      }
                      type="submit"
                    >
                      {isRecordingReceipt ? 'Registrando…' : 'Registrar entrada'}
                    </button>
                  </form>
                </section>

                <section className="overflow-hidden rounded-2xl border border-[#e7ebe4] bg-white shadow-sm">
                  <div className="flex items-center gap-2 border-b border-[#eef1eb] px-5 py-4">
                    <Activity aria-hidden="true" className="text-[#4d8c5f]" size={18} />
                    <h2 className="font-semibold">Movimentações de estoque</h2>
                  </div>
                  {inventoryMovements.length > 0 ? (
                    <div className="overflow-x-auto">
                      <table className="w-full text-left text-sm">
                        <thead className="text-xs text-[#68796e]">
                          <tr className="border-b border-[#eef1eb]">
                            <th className="px-5 py-2">Produto</th>
                            <th className="px-3 py-2">Tipo</th>
                            <th className="px-3 py-2">Quantidade</th>
                            <th className="px-3 py-2">Saldo</th>
                            <th className="px-5 py-2 text-right">Data</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-[#eef1eb]">
                          {inventoryMovements.map((movement) => (
                            <tr key={movement.id}>
                              <td className="px-5 py-3 font-medium text-[#18362b]">
                                {movement.product.name}
                                {movement.reference && (
                                  <span className="block text-xs text-[#87938a]">
                                    Ref.: {movement.reference}
                                  </span>
                                )}
                              </td>
                              <td className="px-3 py-3 text-[#52655a]">
                                {{
                                  receipt: 'Entrada',
                                  sale: 'Venda',
                                  adjustment: 'Ajuste',
                                  waste: 'Perda',
                                  return: 'Devolução',
                                }[movement.type]}
                              </td>
                              <td className="px-3 py-3">
                                {formatQuantity(movement.quantity_delta)} {movement.product.unit}
                              </td>
                              <td className="px-3 py-3">
                                {formatQuantity(movement.balance_after)} {movement.product.unit}
                              </td>
                              <td className="px-5 py-3 text-right text-xs text-[#78877c]">
                                {dateTimeLabel(movement.created_at)}
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  ) : (
                    <EmptyState>Nenhuma movimentação registrada.</EmptyState>
                  )}
                </section>

                <section className="overflow-hidden rounded-2xl border border-[#e7ebe4] bg-white shadow-sm">
                  <div className="flex items-center gap-2 border-b border-[#eef1eb] px-5 py-4">
                    <Activity aria-hidden="true" className="text-[#4d8c5f]" size={18} />
                    <h2 className="font-semibold">Atividade recente da equipe</h2>
                  </div>
                  {dashboard.activity.length > 0 ? (
                    <ul className="divide-y divide-[#eef1eb]">
                      {dashboard.activity.map((item) => (
                        <li
                          className="grid gap-1 px-5 py-3.5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                          key={item.id}
                        >
                          <div>
                            <p className="text-sm font-semibold text-[#31483a]">
                              {actionLabels[item.action] ?? item.action}
                            </p>
                            <p className="mt-0.5 text-xs text-[#78877c]">
                              {item.actor.name} · {activityDetails(item)}
                            </p>
                          </div>
                          <time className="text-xs text-[#87938a]" dateTime={item.created_at}>
                            {dateTimeLabel(item.created_at)}
                          </time>
                        </li>
                      ))}
                    </ul>
                  ) : (
                    <EmptyState>Nenhuma atividade registrada neste período.</EmptyState>
                  )}
                </section>
              </>
            )}
          </div>
        )}
      </main>
    </div>
  )
}

function MetricCard({
  icon,
  label,
  value,
  warning = false,
}: {
  icon: ReactNode
  label: string
  value: string
  warning?: boolean
}) {
  return (
    <article
      className={`rounded-2xl border bg-white p-5 shadow-sm ${
        warning ? 'border-[#f0d7a4]' : 'border-[#e7ebe4]'
      }`}
    >
      <div className="flex items-center justify-between gap-3">
        <p className="text-sm font-medium text-[#78877c]">{label}</p>
        <span
          className={`flex size-9 items-center justify-center rounded-xl ${
            warning ? 'bg-[#fbf2df] text-[#a87921]' : 'bg-[#edf4eb] text-[#4d8c5f]'
          }`}
        >
          {icon}
        </span>
      </div>
      <p className="mt-4 text-2xl font-bold tracking-tight text-[#1c4434]">{value}</p>
    </article>
  )
}

function EmptyState({ children }: { children: string }) {
  return (
    <p className="px-5 py-8 text-center text-sm text-[#87938a]">
      {children}
    </p>
  )
}

function DailySalesChart({
  daily,
}: {
  daily: SalesReport['data']['daily']
}) {
  const maxRevenue = Math.max(
    0,
    ...daily.map((day) => Number(day.revenue)).filter(Number.isFinite),
  )

  return (
    <section
      aria-label="Faturamento diário"
      className="rounded-2xl border border-[#e7ebe4] bg-white p-5 shadow-sm"
    >
      <div className="mb-5 flex items-center justify-between gap-3">
        <div>
          <h2 className="font-semibold">Faturamento por dia</h2>
          <p className="mt-1 text-xs text-[#87938a]">Receita dos canais selecionados</p>
        </div>
        <span className="rounded-full bg-[#edf4eb] px-2.5 py-1 text-xs font-semibold text-[#4d8c5f]">
          {daily.length} {daily.length === 1 ? 'dia' : 'dias'}
        </span>
      </div>
      {daily.length > 0 ? (
        <div
          aria-label="Receita diária"
          className="flex h-44 items-end gap-2 overflow-x-auto pb-1"
          role="list"
        >
          {daily.map((day) => {
            const revenue = Number(day.revenue)
            const height = Number.isFinite(revenue) && maxRevenue > 0
              ? Math.max(4, (revenue / maxRevenue) * 100)
              : 4
            const date = new Date(`${day.date}T00:00:00`)
            const label = Number.isNaN(date.valueOf())
              ? day.date
              : date.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })

            return (
              <div
                aria-label={`${day.date}: ${formatMoney(day.revenue)}, ${day.transactions} vendas`}
                className="flex h-full min-w-10 flex-col items-center justify-end gap-2"
                key={day.date}
                role="listitem"
              >
                <div
                  className="w-5 rounded-t-md bg-[#4d8c5f] transition-all"
                  style={{ height: `${height}%` }}
                  title={formatMoney(day.revenue)}
                />
                <time className="whitespace-nowrap text-[10px] text-[#87938a]" dateTime={day.date}>
                  {label}
                </time>
              </div>
            )
          })}
        </div>
      ) : (
        <EmptyState>Sem vendas neste período.</EmptyState>
      )}
    </section>
  )
}
