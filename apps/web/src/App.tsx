import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react'
import {
  ArrowRight,
  Clock3,
  LayoutDashboard,
  MapPin,
  RefreshCw,
  Search,
  ShoppingBasket,
  ShoppingCart,
  Store,
  Truck,
} from 'lucide-react'
import { CartDrawer } from './features/cart/CartDrawer'
import { ProductCard } from './features/catalog/ProductCard'
import { SkipLink } from './components/SkipLink'
import { toProduct, type CartEntry, type Product } from './features/catalog/products'
import {
  defaultStoreSlug,
  requestJson,
  type CatalogCategory,
  type CatalogProduct,
  type PaginatedResponse,
} from './lib/api'

const AdminDashboard = lazy(() =>
  import('./features/admin/AdminDashboard').then((module) => ({
    default: module.AdminDashboard,
  })),
)
const OnlineCheckout = lazy(() =>
  import('./features/checkout/OnlineCheckout').then((module) => ({
    default: module.OnlineCheckout,
  })),
)
const CustomerOrders = lazy(() =>
  import('./features/orders/CustomerOrders').then((module) => ({
    default: module.CustomerOrders,
  })),
)
const PasswordResetPage = lazy(() =>
  import('./features/auth/PasswordRecovery').then((module) => ({
    default: module.PasswordResetPage,
  })),
)
const StoreOrdersDashboard = lazy(() =>
  import('./features/store-orders/StoreOrdersDashboard').then((module) => ({
    default: module.StoreOrdersDashboard,
  })),
)
const PosDashboard = lazy(() =>
  import('./features/pos/PosDashboard').then((module) => ({
    default: module.PosDashboard,
  })),
)

function LoadingView() {
  return (
    <div className="flex min-h-screen items-center justify-center text-sm text-slate-500">
      Carregando...
    </div>
  )
}

function CatalogSkeleton() {
  return (
    <div aria-label="Carregando produtos" aria-live="polite" className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4" role="status">
      <span className="sr-only">Carregando produtos da loja.</span>
      {Array.from({ length: 8 }, (_, index) => (
        <div aria-hidden="true" className="rounded-[1.35rem] border border-[#e7ebe4] bg-white p-2.5 sm:p-3" key={index}>
          <div className="aspect-[1.08] animate-pulse rounded-[1rem] bg-[#edf1eb] motion-reduce:animate-none" />
          <div className="px-1 pb-1 pt-3.5">
            <div className="h-2.5 w-1/3 animate-pulse rounded bg-[#edf1eb] motion-reduce:animate-none" />
            <div className="mt-3 h-4 w-4/5 animate-pulse rounded bg-[#edf1eb] motion-reduce:animate-none" />
            <div className="mt-5 flex items-center justify-between">
              <div className="h-5 w-1/3 animate-pulse rounded bg-[#edf1eb] motion-reduce:animate-none" />
              <div className="h-10 w-24 animate-pulse rounded-xl bg-[#edf1eb] motion-reduce:animate-none" />
            </div>
          </div>
        </div>
      ))}
    </div>
  )
}

type PasswordResetLink = {
  email: string
  token: string
}

function passwordResetLinkFromLocation(): PasswordResetLink | null {
  const params = new URLSearchParams(window.location.search)
  const email = params.get('email') ?? ''
  const token = params.get('token') ?? ''

  return email || token ? { email, token } : null
}

function App() {
  const [passwordResetLink, setPasswordResetLink] = useState(passwordResetLinkFromLocation)
  const [activeView, setActiveView] = useState<
    'storefront' | 'admin' | 'orders' | 'store-orders' | 'pos'
  >('storefront')
  const [query, setQuery] = useState('')
  const [search, setSearch] = useState('')
  const [categories, setCategories] = useState<CatalogCategory[]>([])
  const [activeCategory, setActiveCategory] = useState('')
  const [products, setProducts] = useState<Product[]>([])
  const [currentPage, setCurrentPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [productCount, setProductCount] = useState(0)
  const [isCatalogLoading, setIsCatalogLoading] = useState(true)
  const [catalogAttempt, setCatalogAttempt] = useState(0)
  const [catalogError, setCatalogError] = useState('')
  const [categoryError, setCategoryError] = useState('')
  const [cart, setCart] = useState<Record<string, CartEntry>>({})
  const [isCartOpen, setIsCartOpen] = useState(false)
  const cartTriggerRef = useRef<HTMLButtonElement>(null)
  const [isCheckoutOpen, setIsCheckoutOpen] = useState(false)
  const previousPage = useRef({ activeView, isCheckoutOpen })

  useEffect(() => {
    const previous = previousPage.current
    previousPage.current = { activeView, isCheckoutOpen }

    const returnedToStorefront =
      activeView === 'storefront' &&
      (previous.activeView !== 'storefront' ||
        (previous.isCheckoutOpen && !isCheckoutOpen))

    if (returnedToStorefront && !isCartOpen) {
      window.requestAnimationFrame(() => {
        document.getElementById('main-content')?.focus()
      })
    }
  }, [activeView, isCartOpen, isCheckoutOpen])

  useEffect(() => {
    let isCurrent = true
    void requestJson<{ data: CatalogCategory[] }>(
      `/stores/${encodeURIComponent(defaultStoreSlug)}/categories`,
    )
      .then(({ data }) => {
        if (isCurrent) {
          setCategories(data)
        }
      })
      .catch((requestError: unknown) => {
        if (isCurrent) {
          setCategoryError(
            requestError instanceof Error
              ? requestError.message
              : 'Não foi possível carregar as categorias.',
          )
        }
      })

    return () => {
      isCurrent = false
    }
  }, [])

  useEffect(() => {
    const timeoutId = window.setTimeout(() => {
      setSearch(query.trim())
      setCurrentPage(1)
    }, 250)

    return () => window.clearTimeout(timeoutId)
  }, [query])

  useEffect(() => {
    let isCurrent = true
    const loadProducts = async () => {
      setIsCatalogLoading(true)
      setCatalogError('')
      const params = new URLSearchParams({
        page: String(currentPage),
        per_page: '12',
      })
      if (search) {
        params.set('search', search)
      }
      if (activeCategory) {
        params.set('category', activeCategory)
      }

      try {
        const response = await requestJson<PaginatedResponse<CatalogProduct>>(
          `/stores/${encodeURIComponent(defaultStoreSlug)}/products?${params.toString()}`,
        )
        const items = response.data.map(toProduct)
        if (isCurrent) {
          setProducts(items)
          setProductCount(response.meta.total)
          setCurrentPage(response.meta.current_page)
          setLastPage(response.meta.last_page)
        }
      } catch (requestError) {
        if (isCurrent) {
          setProducts([])
          setProductCount(0)
          setCatalogError(
            requestError instanceof Error
              ? requestError.message
              : 'Não foi possível carregar os produtos.',
          )
        }
      } finally {
        if (isCurrent) {
          setIsCatalogLoading(false)
        }
      }
    }

    void loadProducts()
    return () => {
      isCurrent = false
    }
  }, [activeCategory, catalogAttempt, currentPage, search])

  const cartEntries = useMemo(() => Object.values(cart), [cart])
  const cartItemCount = useMemo(
    () => cartEntries.reduce((count, entry) => count + entry.quantity, 0),
    [cartEntries],
  )
  const cartTotal = useMemo(
    () =>
      cartEntries.reduce(
        (total, entry) => total + entry.product.price * entry.quantity,
        0,
      ),
    [cartEntries],
  )

  const addToCart = (product: Product) => {
    setCart((currentCart) => {
      const currentEntry = currentCart[product.id]
      return {
        ...currentCart,
        [product.id]: {
          product,
          quantity: (currentEntry?.quantity ?? 0) + 1,
        },
      }
    })
  }

  const changeQuantity = (productId: string, change: number) => {
    setCart((currentCart) => {
      const currentEntry = currentCart[productId]
      if (!currentEntry) {
        return currentCart
      }

      const nextQuantity = currentEntry.quantity + change
      const nextCart = { ...currentCart }

      if (nextQuantity <= 0) {
        delete nextCart[productId]
      } else {
        nextCart[productId] = { ...currentEntry, quantity: nextQuantity }
      }

      return nextCart
    })
  }
  const closeCart = useCallback(() => {
    setIsCartOpen(false)
    window.requestAnimationFrame(() => cartTriggerRef.current?.focus())
  }, [])

  if (passwordResetLink) {
    return (
      <Suspense fallback={<LoadingView />}>
        <PasswordResetPage
          email={passwordResetLink.email}
          onBack={() => {
            const url = new URL(window.location.href)
            url.searchParams.delete('token')
            url.searchParams.delete('email')
            window.history.replaceState(null, '', `${url.pathname}${url.search}${url.hash}`)
            setPasswordResetLink(null)
          }}
          token={passwordResetLink.token}
        />
      </Suspense>
    )
  }

  if (activeView === 'admin') {
    return (
      <Suspense fallback={<LoadingView />}>
        <AdminDashboard onBack={() => setActiveView('storefront')} />
      </Suspense>
    )
  }

  if (activeView === 'orders') {
    return (
      <Suspense fallback={<LoadingView />}>
        <CustomerOrders onBack={() => setActiveView('storefront')} />
      </Suspense>
    )
  }

  if (activeView === 'store-orders') {
    return (
      <Suspense fallback={<LoadingView />}>
        <StoreOrdersDashboard onBack={() => setActiveView('storefront')} />
      </Suspense>
    )
  }

  if (activeView === 'pos') {
    return (
      <Suspense fallback={<LoadingView />}>
        <PosDashboard onBack={() => setActiveView('storefront')} />
      </Suspense>
    )
  }

  if (isCheckoutOpen) {
    return (
      <Suspense fallback={<LoadingView />}>
        <OnlineCheckout
          entries={cartEntries}
          onBack={() => {
            setIsCheckoutOpen(false)
            setIsCartOpen(true)
          }}
          onComplete={() => setCart({})}
          onContinueShopping={() => setIsCheckoutOpen(false)}
        />
      </Suspense>
    )
  }

  return (
    <div className="min-h-screen bg-[#f7f8f3] text-[#18362b]">
      <SkipLink />
      <div className="bg-[#1c4434] px-4 py-2 text-center text-xs font-medium text-white sm:text-sm">
        <span>Entrega ou retirada, você escolhe</span>
        <span className="mx-3 hidden text-white/40 sm:inline">|</span>
        <span className="hidden sm:inline">Demonstração: nenhum pagamento real é cobrado</span>
      </div>

      <header className="border-b border-[#e7ebe4] bg-white">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-4 px-4 py-4 sm:px-6 lg:flex-nowrap lg:px-8">
          <a
            className="flex shrink-0 items-center gap-3"
            href="#inicio"
            aria-label="MarketHub, página inicial"
          >
            <span className="flex size-11 items-center justify-center rounded-2xl bg-[#e6f0e7] text-[#1c543c]">
              <ShoppingBasket aria-hidden="true" size={23} strokeWidth={2.2} />
            </span>
            <span>
              <span className="block text-xl font-bold tracking-tight">
                Market<span className="text-[#4d8c5f]">Hub</span>
              </span>
              <span className="block text-[10px] font-semibold tracking-[0.16em] text-[#58695c]">
                MERCADO DO SEU BAIRRO
              </span>
            </span>
          </a>

          <div className="hidden shrink-0 items-center gap-2 rounded-xl border border-[#e7ebe4] px-3 py-2.5 lg:flex">
            <MapPin aria-hidden="true" className="text-[#4d8c5f]" size={18} />
            <span>
              <span className="block text-[10px] font-medium text-[#58695c]">
                Receba ou retire
              </span>
              <span className="block text-sm font-semibold">Escolha no checkout</span>
            </span>
          </div>

          <label className="relative order-3 w-full lg:order-none lg:mx-2 lg:flex-1">
            <span className="sr-only">Buscar produtos</span>
            <Search
              aria-hidden="true"
              className="absolute left-4 top-1/2 -translate-y-1/2 text-[#819087]"
              size={19}
            />
            <input
              className="w-full rounded-xl border border-[#e7ebe4] bg-[#f8faf7] py-3 pl-11 pr-4 text-sm outline-none transition placeholder:text-[#8b978f] focus:border-[#70a77a] focus:bg-white focus:ring-4 focus:ring-[#70a77a]/10"
              onChange={(event) => setQuery(event.target.value)}
              maxLength={100}
              placeholder="O que você está procurando?"
              type="search"
              value={query}
            />
          </label>

          <button
            aria-label={`Abrir carrinho. ${cartItemCount} ${cartItemCount === 1 ? 'produto' : 'produtos'}`}
            className="relative ml-auto flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#1c4434] text-white transition hover:bg-[#285c45] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4d8c5f]"
            onClick={() => setIsCartOpen(true)}
            ref={cartTriggerRef}
            type="button"
          >
            <ShoppingCart aria-hidden="true" size={20} />
            {cartItemCount > 0 && (
              <span
                aria-hidden="true"
                className="absolute -right-1.5 -top-1.5 flex size-5 items-center justify-center rounded-full bg-[#f4b740] text-[10px] font-bold text-[#18362b]"
              >
                {cartItemCount}
              </span>
            )}
          </button>
        </div>
      </header>

      <nav
        aria-label="Categorias de produtos"
        className="overflow-x-auto border-b border-[#e7ebe4] bg-white"
      >
        <div className="mx-auto flex max-w-7xl items-center gap-7 whitespace-nowrap px-4 py-3 text-sm font-medium text-[#68796e] sm:px-6 lg:px-8">
          <a className="text-[#285c45]" href="#produtos">
            Comprar
          </a>
          <a className="transition hover:text-[#285c45]" href="#beneficios">
            Como funciona
          </a>
          <button
            aria-label="Consultar meus pedidos"
            className="inline-flex shrink-0 items-center gap-2 text-sm font-medium text-[#68796e] transition hover:text-[#285c45]"
            onClick={() => setActiveView('orders')}
            type="button"
          >
            <ShoppingBasket aria-hidden="true" size={16} />
            Meus pedidos
          </button>
          <button
            aria-label="Gerenciar pedidos da loja"
            className="inline-flex shrink-0 items-center gap-2 text-sm font-medium text-[#68796e] transition hover:text-[#285c45]"
            onClick={() => setActiveView('store-orders')}
            type="button"
          >
            <Truck aria-hidden="true" size={16} />
            Pedidos da loja
          </button>
          <button
            aria-label="Abrir ponto de venda"
            className="inline-flex shrink-0 items-center gap-2 text-sm font-medium text-[#68796e] transition hover:text-[#285c45]"
            onClick={() => setActiveView('pos')}
            type="button"
          >
            <ShoppingCart aria-hidden="true" size={16} />
            PDV
          </button>
          <span className="hidden text-[#d3dbd3] sm:inline">|</span>
          <span className="hidden items-center gap-2 text-[#58695c] sm:inline-flex">
            <Store aria-hidden="true" size={16} />
            Loja de demonstração
          </span>
          <button
            aria-label="Abrir painel da loja"
            className="ml-auto inline-flex shrink-0 items-center gap-2 rounded-xl bg-[#eaf2e9] px-3 py-2 text-xs font-semibold text-[#285c45] transition hover:bg-[#dcebdd] sm:text-sm"
            onClick={() => setActiveView('admin')}
            type="button"
          >
            <LayoutDashboard aria-hidden="true" size={16} />
            Painel da loja
          </button>
        </div>
      </nav>

      <main
        className="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 sm:pt-8 lg:px-8"
        id="main-content"
        tabIndex={-1}
      >
        <section className="relative isolate overflow-hidden rounded-[2rem] bg-[#1c4434] px-6 py-10 text-white sm:px-10 sm:py-14 lg:px-14 lg:py-16" id="inicio">
          <div
            aria-hidden="true"
            className="absolute -right-20 -top-28 -z-10 size-96 rounded-full bg-[#76a86f]/20 blur-2xl"
          />
          <div
            aria-hidden="true"
            className="absolute -bottom-48 right-1/4 -z-10 size-96 rounded-full bg-[#d5a649]/15 blur-3xl"
          />
          <div className="grid items-center gap-10 lg:grid-cols-[1.1fr_0.9fr]">
            <div className="max-w-2xl">
              <span className="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1.5 text-xs font-medium text-[#d8ead8]">
                <span className="size-1.5 rounded-full bg-[#b8d68d]" />
                Seu mercado, mais perto
              </span>
              <h1 className="mt-5 max-w-xl text-4xl font-semibold leading-[1.08] tracking-tight sm:text-5xl lg:text-6xl">
                Fresquinho na sua casa. Simples assim.
              </h1>
              <p className="mt-5 max-w-lg text-base leading-7 text-white/75 sm:text-lg">
                Produtos selecionados para a sua rotina, com a praticidade de
                comprar do seu jeito.
              </p>
              <a
                className="mt-8 inline-flex items-center gap-2 rounded-xl bg-[#f3c76a] px-5 py-3 text-sm font-semibold text-[#263d2c] transition hover:bg-[#f8d789] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                href="#produtos"
              >
                Explorar produtos
                <ArrowRight aria-hidden="true" size={17} />
              </a>
              <p className="mt-5 text-xs text-white/60">
                Entrega ou retirada. Você escolhe.
              </p>
            </div>

            <div
              aria-hidden="true"
              className="relative mx-auto hidden h-64 w-full max-w-md items-center justify-center sm:flex"
            >
              <div className="absolute size-56 rounded-full border border-white/10 bg-white/[0.04]" />
              <div className="absolute right-8 top-5 flex size-24 rotate-6 items-center justify-center rounded-[2rem] bg-[#f4c968] text-5xl shadow-xl shadow-black/10">
                🍊
              </div>
              <div className="absolute bottom-7 left-7 flex size-28 -rotate-6 items-center justify-center rounded-[2.25rem] bg-[#d5e6ca] text-6xl shadow-xl shadow-black/10">
                🥑
              </div>
              <div className="absolute bottom-4 right-10 flex size-24 rotate-3 items-center justify-center rounded-[2rem] bg-[#e8a4a0] text-5xl shadow-xl shadow-black/10">
                🍓
              </div>
              <div className="relative z-10 flex size-36 -translate-y-2 items-center justify-center rounded-[2.75rem] bg-[#f7f8f3] text-7xl shadow-2xl shadow-black/20">
                🥬
              </div>
              <div className="absolute left-0 top-6 rounded-full bg-white px-4 py-2 text-xs font-semibold text-[#285c45] shadow-lg">
                Fresquinho todo dia
              </div>
            </div>
          </div>
        </section>

        <section
          aria-label="Benefícios MarketHub"
          className="my-8 grid gap-3 sm:grid-cols-3"
          id="beneficios"
        >
          <div className="flex items-center gap-3 rounded-2xl border border-[#e7ebe4] bg-white p-4">
            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#edf4eb] text-[#4d8c5f]">
              <Truck aria-hidden="true" size={20} />
            </span>
            <span>
              <span className="block text-sm font-semibold">Receba em casa</span>
              <span className="mt-0.5 block text-xs text-[#58695c]">
                Escolha o melhor horário
              </span>
            </span>
          </div>
          <div className="flex items-center gap-3 rounded-2xl border border-[#e7ebe4] bg-white p-4">
            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#fbf2df] text-[#b48225]">
              <Store aria-hidden="true" size={20} />
            </span>
            <span>
              <span className="block text-sm font-semibold">
                Retire na loja
              </span>
              <span className="mt-0.5 block text-xs text-[#58695c]">
                Seu pedido pronto para buscar
              </span>
            </span>
          </div>
          <div className="flex items-center gap-3 rounded-2xl border border-[#e7ebe4] bg-white p-4">
            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#f8eae8] text-[#bb6e62]">
              <Clock3 aria-hidden="true" size={20} />
            </span>
            <span>
              <span className="block text-sm font-semibold">
                No seu tempo
              </span>
              <span className="mt-0.5 block text-xs text-[#58695c]">
                Compre quando quiser
              </span>
            </span>
          </div>
        </section>

        <section className="pt-5" id="produtos">
          <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
              <p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#376d47]">
                Escolhas fresquinhas
              </p>
              <h2 className="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">
                Um pouco do que você ama
              </h2>
              <p className="mt-2 text-sm text-[#58695c]">
                Qualidade para a sua mesa, todos os dias.
              </p>
            </div>
            <span className="text-sm text-[#58695c]">
              {productCount}{' '}
              {productCount === 1 ? 'produto' : 'produtos'}
            </span>
          </div>

          {categoryError && (
            <p className="mt-4 rounded-xl bg-[#fff4f2] px-4 py-3 text-sm text-[#8b3d34]" role="alert">
              {categoryError}
            </p>
          )}
          <div
            aria-label="Filtrar por categoria"
            className="mt-6 flex gap-2 overflow-x-auto pb-2"
            role="group"
          >
            <button
              aria-pressed={activeCategory === ''}
              className={`shrink-0 rounded-full px-4 py-2 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4d8c5f] ${
                activeCategory === ''
                  ? 'bg-[#1c4434] text-white'
                  : 'border border-[#e0e7df] bg-white text-[#617267] hover:border-[#9bbca0] hover:text-[#285c45]'
              }`}
              onClick={() => {
                setActiveCategory('')
                setCurrentPage(1)
              }}
              type="button"
            >
              Todos
            </button>
            {categories.map((category) => (
              <button
                aria-pressed={activeCategory === category.slug}
                className={`shrink-0 rounded-full px-4 py-2 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4d8c5f] ${
                  activeCategory === category.slug
                    ? 'bg-[#1c4434] text-white'
                    : 'border border-[#e0e7df] bg-white text-[#617267] hover:border-[#9bbca0] hover:text-[#285c45]'
                }`}
                key={category.id}
                onClick={() => {
                  setActiveCategory(category.slug)
                  setCurrentPage(1)
                }}
                type="button"
              >
                {category.name}
              </button>
            ))}
          </div>

          {catalogError && (
            <p className="mt-4 rounded-xl bg-[#fff4f2] px-4 py-3 text-sm text-[#8b3d34]" role="alert">
              {catalogError}
            </p>
          )}

          {isCatalogLoading ? (
            <CatalogSkeleton />
          ) : products.length > 0 ? (
            <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4">
              {products.map((product) => (
                <ProductCard
                  key={product.id}
                  onAdd={addToCart}
                  product={product}
                  quantity={cart[product.id]?.quantity ?? 0}
                />
              ))}
            </div>
          ) : (
            <div className="mt-5 rounded-2xl border border-dashed border-[#cbd8cc] bg-white px-6 py-12 text-center">
              <p className="font-semibold">
                {catalogError
                  ? 'Os produtos estão indisponíveis no momento.'
                  : 'Não encontramos esse produto.'}
              </p>
              <p className="mt-2 text-sm text-[#58695c]">
                {catalogError
                  ? 'Verifique a conexão com a API e tente novamente.'
                  : 'Tente outro nome ou escolha uma categoria diferente.'}
              </p>
              {catalogError ? (
                <button
                  className="mt-5 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#1c4434] px-4 text-sm font-semibold text-white transition hover:bg-[#285c45] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4d8c5f]"
                  onClick={() => setCatalogAttempt((attempt) => attempt + 1)}
                  type="button"
                >
                  <RefreshCw aria-hidden="true" size={16} />
                  Tentar novamente
                </button>
              ) : (
                <button
                  className="mt-5 inline-flex min-h-11 items-center justify-center rounded-xl border border-[#d9e2d8] px-4 text-sm font-semibold text-[#285c45] transition hover:bg-[#f5f8f4] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4d8c5f]"
                  onClick={() => {
                    setQuery('')
                    setActiveCategory('')
                    setCurrentPage(1)
                  }}
                  type="button"
                >
                  Limpar busca e filtros
                </button>
              )}
            </div>
          )}

          {!isCatalogLoading && !catalogError && lastPage > 1 && (
            <nav aria-label="Paginação de produtos" className="mt-6 flex items-center justify-center gap-4">
              <button
                className="rounded-xl border border-[#e0e7df] bg-white px-4 py-2 text-sm font-semibold text-[#285c45] disabled:cursor-not-allowed disabled:opacity-50"
                disabled={currentPage <= 1}
                onClick={() => setCurrentPage((page) => page - 1)}
                type="button"
              >
                Anterior
              </button>
              <span className="text-sm text-[#58695c]">
                Página {currentPage} de {lastPage}
              </span>
              <button
                className="rounded-xl border border-[#e0e7df] bg-white px-4 py-2 text-sm font-semibold text-[#285c45] disabled:cursor-not-allowed disabled:opacity-50"
                disabled={currentPage >= lastPage}
                onClick={() => setCurrentPage((page) => page + 1)}
                type="button"
              >
                Próxima
              </button>
            </nav>
          )}
        </section>
      </main>

      <footer className="border-t border-[#e2e8e1] bg-white">
        <div className="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-6 text-xs text-[#58695c] sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
          <span className="font-semibold text-[#285c45]">MarketHub</span>
          <span>Um mercado mais perto da sua rotina. Demonstração sem cobranças reais.</span>
        </div>
      </footer>

      {isCartOpen && (
        <CartDrawer
          entries={cartEntries}
          itemCount={cartItemCount}
          onAdd={addToCart}
          onChangeQuantity={changeQuantity}
          onCheckout={() => {
            setIsCartOpen(false)
            setIsCheckoutOpen(true)
          }}
          onClose={closeCart}
          total={cartTotal}
        />
      )}
    </div>
  )
}

export default App
