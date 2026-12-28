import { useEffect, useRef, useState, type FormEvent } from 'react'
import { ArrowLeft, CheckCircle2, ShoppingBag, Truck } from 'lucide-react'
import { formatCurrency } from '../../lib/currency'
import { createIdempotencyKey } from '../../lib/idempotency'
import {
  defaultStoreSlug,
  requestJson,
  type CustomerAddress,
  type CustomerAddressesResponse,
  type LoginResponse,
  type OrderResponse,
} from '../../lib/api'
import { PasswordRecoveryForm } from '../auth/PasswordRecovery'
import type { CartEntry } from '../catalog/products'
import { SkipLink } from '../../components/SkipLink'

type OnlineCheckoutProps = {
  entries: CartEntry[]
  onComplete: () => void
  onBack: () => void
  onContinueShopping: () => void
}

type AuthMode = 'login' | 'register'
type FulfillmentMethod = 'delivery' | 'pickup'
type AddressMode = 'saved' | 'manual'

function formatAddress(address: CustomerAddress): string {
  return [
    address.recipient_name,
    address.address_line1,
    address.address_line2,
    address.city,
    address.state,
    address.postal_code,
  ]
    .filter((part): part is string => Boolean(part))
    .join(', ')
}

export function OnlineCheckout({
  entries,
  onComplete,
  onBack,
  onContinueShopping,
}: OnlineCheckoutProps) {
  const [authMode, setAuthMode] = useState<AuthMode>('login')
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [isRecoveringPassword, setIsRecoveringPassword] = useState(false)
  const [token, setToken] = useState('')
  const [customerName, setCustomerName] = useState('')
  const [fulfillmentMethod, setFulfillmentMethod] =
    useState<FulfillmentMethod>('pickup')
  const [deliveryAddress, setDeliveryAddress] = useState('')
  const [addresses, setAddresses] = useState<CustomerAddress[]>([])
  const [selectedAddressId, setSelectedAddressId] = useState<number | null>(null)
  const [addressMode, setAddressMode] = useState<AddressMode>('manual')
  const [addressesLoadedForToken, setAddressesLoadedForToken] = useState('')
  const [addressError, setAddressError] = useState('')
  const [couponCode, setCouponCode] = useState('')
  const [order, setOrder] = useState<OrderResponse['data'] | null>(null)
  const [error, setError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const orderRequest = useRef<{ fingerprint: string; key: string } | null>(null)
  const isLoadingAddresses = Boolean(token) && addressesLoadedForToken !== token

  useEffect(() => {
    if (!token) {
      return
    }

    let cancelled = false

    requestJson<CustomerAddressesResponse>('/auth/addresses', { token })
      .then((response) => {
        if (cancelled) {
          return
        }

        setAddresses(response.data)
        const defaultAddress =
          response.data.find((address) => address.is_default) ?? response.data[0]
        setSelectedAddressId(defaultAddress?.id ?? null)
        setAddressMode(defaultAddress ? 'saved' : 'manual')
      })
      .catch((requestError) => {
        if (!cancelled) {
          setAddressError(
            requestError instanceof Error
              ? requestError.message
              : 'Não foi possível carregar os endereços salvos.',
          )
          setAddressMode('manual')
        }
      })
      .finally(() => {
        if (!cancelled) {
          setAddressesLoadedForToken(token)
        }
      })

    return () => {
      cancelled = true
    }
  }, [token])

  const handleAuthentication = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setIsSubmitting(true)

    try {
      const result = await requestJson<LoginResponse>(
        authMode === 'register' ? '/auth/register' : '/auth/login',
        {
          method: 'POST',
          body: {
            email,
            password,
            device_name: 'markethub-web-storefront',
            ...(authMode === 'register'
              ? { name, password_confirmation: passwordConfirmation }
              : {}),
          },
        },
      )
      setToken(result.access_token)
      setAddressError('')
      setCustomerName(result.user.name)
      setPassword('')
      setPasswordConfirmation('')
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível autenticar sua conta.',
      )
    } finally {
      setIsSubmitting(false)
    }
  }

  const handlePlaceOrder = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setIsSubmitting(true)

    try {
      const selectedAddress = addresses.find(
        (address) => address.id === selectedAddressId,
      )
      const resolvedDeliveryAddress =
        fulfillmentMethod === 'delivery' && addressMode === 'saved'
          ? selectedAddress
            ? formatAddress(selectedAddress)
            : ''
          : deliveryAddress.trim()

      if (fulfillmentMethod === 'delivery' && !resolvedDeliveryAddress) {
        throw new Error('Selecione um endereço salvo ou informe outro endereço.')
      }

      const body = {
        fulfillment_method: fulfillmentMethod,
        ...(fulfillmentMethod === 'delivery'
          ? { delivery_address: resolvedDeliveryAddress }
          : {}),
        ...(couponCode.trim() ? { coupon_code: couponCode.trim() } : {}),
        items: entries.map(({ product, quantity }) => ({
          product_id: Number(product.id),
          quantity: String(quantity),
        })),
      }
      const fingerprint = JSON.stringify(body)
      if (orderRequest.current?.fingerprint !== fingerprint) {
        orderRequest.current = { fingerprint, key: createIdempotencyKey() }
      }

      const result = await requestJson<OrderResponse>(
        `/stores/${encodeURIComponent(defaultStoreSlug)}/orders`,
        {
          method: 'POST',
          token,
          body,
          idempotencyKey: orderRequest.current.key,
        },
      )
      setOrder(result.data)
      orderRequest.current = null
      onComplete()
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível finalizar seu pedido.',
      )
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="min-h-screen bg-[#f7f8f3] text-[#18362b]">
      <SkipLink focusMainOnMount />
      <header className="border-b border-[#e7ebe4] bg-white">
        <div className="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
          <div>
            <p className="text-xl font-bold tracking-tight">
              Market<span className="text-[#4d8c5f]">Hub</span>
            </p>
            <p className="text-[10px] font-semibold tracking-[0.16em] text-[#58695c]">
              FINALIZAR COMPRA
            </p>
          </div>
          <button
            className="inline-flex items-center gap-2 rounded-xl border border-[#e7ebe4] px-3 py-2 text-sm font-semibold text-[#52655a] transition hover:bg-[#f7f8f3]"
            onClick={onBack}
            type="button"
          >
            <ArrowLeft aria-hidden="true" size={16} />
            Voltar à sacola
          </button>
        </div>
      </header>

      <main className="mx-auto max-w-5xl px-4 py-8 sm:px-6" id="main-content" tabIndex={-1}>
        {order ? (
          <section className="mx-auto max-w-xl rounded-3xl border border-[#e7ebe4] bg-white p-6 text-center shadow-sm sm:p-9">
            <span className="mx-auto flex size-16 items-center justify-center rounded-2xl bg-[#e8f3e7] text-[#36804c]">
              <CheckCircle2 aria-hidden="true" size={34} />
            </span>
            <p className="mt-5 text-xs font-semibold uppercase tracking-[0.16em] text-[#376d47]">
              Pedido confirmado
            </p>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight">
              Obrigado, {customerName}!
            </h1>
            <p className="mt-3 text-sm text-[#58695c]">
              Pedido #{order.id} · {order.fulfillment_method === 'delivery' ? 'Entrega' : 'Retirada'}
            </p>
            <p className="mt-6 text-sm text-[#68796e]">Total confirmado pela loja</p>
            <p className="mt-1 text-3xl font-bold text-[#1c4434]">
              {formatCurrency(Number(order.total))}
            </p>
            {order.coupon_code && order.discount_amount && (
              <p className="mt-3 text-sm text-[#4d8c5f]">
                Cupom {order.coupon_code} · desconto de{' '}
                {formatCurrency(Number(order.discount_amount))}
              </p>
            )}
            <p className="mt-4 rounded-xl bg-[#f7f8f3] px-4 py-3 text-sm text-[#68796e]">
              Pagamento simulado aprovado. Este ambiente não realiza cobranças reais.
            </p>
            <button
              className="mt-6 w-full rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45]"
              onClick={onContinueShopping}
              type="button"
            >
              Continuar comprando
            </button>
          </section>
        ) : (
          <>
            <div className="mb-7">
              <p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#376d47]">
                Sua compra
              </p>
              <h1 className="mt-2 text-3xl font-semibold tracking-tight">
                {token ? 'Entrega ou retirada' : 'Acesse sua conta'}
              </h1>
              <p className="mt-2 max-w-2xl text-sm leading-6 text-[#58695c]">
                {token
                  ? `Olá, ${customerName}. Escolha como deseja receber seu pedido.`
                  : 'Entre ou crie uma conta para confirmar seu pedido com segurança.'}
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

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
              <section className="rounded-3xl border border-[#e7ebe4] bg-white p-6 shadow-sm sm:p-8">
                {!token ? (
                  isRecoveringPassword ? (
                    <PasswordRecoveryForm
                      initialEmail={email}
                      onCancel={() => setIsRecoveringPassword(false)}
                    />
                  ) : (
                    <>
                      <div className="mb-6 flex rounded-xl bg-[#f4f6f2] p-1">
                        <button
                          aria-pressed={authMode === 'login'}
                          className={`flex-1 rounded-lg px-3 py-2.5 text-sm font-semibold transition ${
                            authMode === 'login'
                              ? 'bg-white text-[#1c4434] shadow-sm'
                              : 'text-[#58695c]'
                          }`}
                          onClick={() => {
                            setAuthMode('login')
                            setError('')
                          }}
                          type="button"
                        >
                          Entrar
                        </button>
                        <button
                          aria-pressed={authMode === 'register'}
                          className={`flex-1 rounded-lg px-3 py-2.5 text-sm font-semibold transition ${
                            authMode === 'register'
                              ? 'bg-white text-[#1c4434] shadow-sm'
                              : 'text-[#58695c]'
                          }`}
                          onClick={() => {
                            setAuthMode('register')
                            setError('')
                          }}
                          type="button"
                        >
                          Criar conta
                        </button>
                      </div>
                      <form
                        className="space-y-4"
                        onSubmit={(event) => void handleAuthentication(event)}
                      >
                        {authMode === 'register' && (
                          <label className="block text-sm font-medium text-[#52655a]">
                            Nome completo
                            <input
                              autoComplete="name"
                              className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                              maxLength={120}
                              onChange={(event) => setName(event.target.value)}
                              required
                              value={name}
                            />
                          </label>
                        )}
                        <label className="block text-sm font-medium text-[#52655a]">
                          E-mail
                          <input
                            autoFocus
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
                            autoComplete={
                              authMode === 'register' ? 'new-password' : 'current-password'
                            }
                            className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                            minLength={authMode === 'register' ? 12 : undefined}
                            onChange={(event) => setPassword(event.target.value)}
                            required
                            type="password"
                            value={password}
                          />
                        </label>
                        {authMode === 'register' && (
                          <p className="mt-1 text-xs text-[#87938a]">
                            Use pelo menos 12 caracteres.
                          </p>
                        )}
                        {authMode === 'register' && (
                          <label className="block text-sm font-medium text-[#52655a]">
                            Confirme a senha
                            <input
                              autoComplete="new-password"
                              className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                              minLength={12}
                              onChange={(event) => setPasswordConfirmation(event.target.value)}
                              required
                              type="password"
                              value={passwordConfirmation}
                            />
                          </label>
                        )}
                        <button
                          className="w-full rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60"
                          disabled={isSubmitting}
                          type="submit"
                        >
                          {isSubmitting
                            ? 'Conectando…'
                            : authMode === 'register'
                              ? 'Criar conta e continuar'
                              : 'Entrar e continuar'}
                        </button>
                      </form>
                      {authMode === 'login' && (
                        <button
                          className="mt-4 text-sm font-semibold text-[#285c45] transition hover:text-[#1c4434]"
                          onClick={() => setIsRecoveringPassword(true)}
                          type="button"
                        >
                          Esqueceu a senha?
                        </button>
                      )}
                      <p className="mt-5 text-xs leading-5 text-[#87938a]">
                        A sessão fica somente na memória desta etapa. A conta de cliente não recebe permissões de funcionário.
                      </p>
                    </>
                  )
                ) : (
                  <>
                    <h2 className="text-lg font-semibold">Como deseja receber?</h2>
                    <form
                      className="mt-5 space-y-5"
                      onSubmit={(event) => void handlePlaceOrder(event)}
                    >
                      <fieldset className="space-y-3">
                        <legend className="sr-only">Forma de recebimento</legend>
                        <label className="flex cursor-pointer items-start gap-3 rounded-xl border border-[#e1e9e0] p-4 transition has-[:checked]:border-[#70a77a] has-[:checked]:bg-[#f5faf4]">
                          <input
                            checked={fulfillmentMethod === 'pickup'}
                            className="mt-1 accent-[#285c45]"
                            name="fulfillment"
                            onChange={() => setFulfillmentMethod('pickup')}
                            type="radio"
                          />
                          <span>
                            <span className="flex items-center gap-2 text-sm font-semibold">
                              <ShoppingBag aria-hidden="true" size={16} />
                              Retirar na loja
                            </span>
                            <span className="mt-1 block text-xs text-[#58695c]">
                              Sem taxa de entrega.
                            </span>
                          </span>
                        </label>
                        <label className="flex cursor-pointer items-start gap-3 rounded-xl border border-[#e1e9e0] p-4 transition has-[:checked]:border-[#70a77a] has-[:checked]:bg-[#f5faf4]">
                          <input
                            checked={fulfillmentMethod === 'delivery'}
                            className="mt-1 accent-[#285c45]"
                            name="fulfillment"
                            onChange={() => setFulfillmentMethod('delivery')}
                            type="radio"
                          />
                          <span>
                            <span className="flex items-center gap-2 text-sm font-semibold">
                              <Truck aria-hidden="true" size={16} />
                              Receber em casa
                            </span>
                            <span className="mt-1 block text-xs text-[#58695c]">
                              Informe o endereço para entrega.
                            </span>
                          </span>
                        </label>
                      </fieldset>
                      {fulfillmentMethod === 'delivery' && (
                        <div className="space-y-4">
                          {isLoadingAddresses ? (
                            <p className="text-sm text-[#58695c]">
                              Carregando endereços salvos…
                            </p>
                          ) : addresses.length > 0 ? (
                            <>
                              <fieldset className="space-y-2">
                                <legend className="text-sm font-semibold text-[#52655a]">
                                  Endereço de entrega
                                </legend>
                                <label className="flex items-center gap-2 text-sm text-[#52655a]">
                                  <input
                                    checked={addressMode === 'saved'}
                                    name="address-mode"
                                    onChange={() => setAddressMode('saved')}
                                    type="radio"
                                  />
                                  Usar endereço salvo
                                </label>
                                <label className="flex items-center gap-2 text-sm text-[#52655a]">
                                  <input
                                    checked={addressMode === 'manual'}
                                    name="address-mode"
                                    onChange={() => setAddressMode('manual')}
                                    type="radio"
                                  />
                                  Digitar outro endereço
                                </label>
                              </fieldset>
                              {addressMode === 'saved' ? (
                                <label className="block text-sm font-medium text-[#52655a]">
                                  Endereço salvo
                                  <select
                                    aria-label="Endereço salvo"
                                    className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                                    onChange={(event) =>
                                      setSelectedAddressId(Number(event.target.value))
                                    }
                                    value={selectedAddressId ?? ''}
                                  >
                                    {addresses.map((address) => (
                                      <option key={address.id} value={address.id}>
                                        {address.label || 'Endereço'}
                                        {address.is_default ? ' · padrão' : ''}
                                        {' — '}
                                        {address.address_line1}, {address.city}
                                      </option>
                                    ))}
                                  </select>
                                </label>
                              ) : (
                                <label className="block text-sm font-medium text-[#52655a]">
                                  Endereço de entrega
                                  <textarea
                                    autoComplete="street-address"
                                    className="mt-1.5 min-h-24 w-full resize-y rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                                    maxLength={1000}
                                    minLength={10}
                                    onChange={(event) =>
                                      setDeliveryAddress(event.target.value)
                                    }
                                    required
                                    value={deliveryAddress}
                                  />
                                </label>
                              )}
                            </>
                          ) : (
                            <label className="block text-sm font-medium text-[#52655a]">
                              Endereço de entrega
                              <textarea
                                autoComplete="street-address"
                                className="mt-1.5 min-h-24 w-full resize-y rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                                maxLength={1000}
                                minLength={10}
                                onChange={(event) =>
                                  setDeliveryAddress(event.target.value)
                                }
                                required
                                value={deliveryAddress}
                              />
                            </label>
                          )}
                          {addressError && (
                            <p className="text-xs text-[#8b3d34]" role="alert">
                              {addressError}
                            </p>
                          )}
                        </div>
                      )}
                      <p className="rounded-xl bg-[#f7f8f3] px-4 py-3 text-xs leading-5 text-[#68796e]">
                        A API valida o estoque e calcula os preços e o total final. O pagamento deste MVP é simulado.
                      </p>
                      <label className="block">
                        <span className="mb-1.5 block text-sm font-semibold text-[#52655a]">
                          Cupom de desconto
                        </span>
                        <input
                          aria-label="Cupom de desconto"
                          className="w-full rounded-xl border border-[#dbe5dc] px-4 py-3 text-sm outline-none transition placeholder:text-[#a0aaa2] focus:border-[#70a77a] focus:ring-2 focus:ring-[#70a77a]/20"
                          maxLength={64}
                          onChange={(event) => setCouponCode(event.target.value)}
                          placeholder="Ex.: MARKETHUB10"
                          type="text"
                          value={couponCode}
                        />
                        <span className="mt-1.5 block text-xs text-[#87938a]">
                          O cupom é validado pela API antes da confirmação.
                        </span>
                      </label>
                      <button
                        className="w-full rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60"
                        disabled={isSubmitting || entries.length === 0}
                        type="submit"
                      >
                        {isSubmitting ? 'Confirmando pedido…' : 'Confirmar pedido'}
                      </button>
                    </form>
                  </>
                )}
              </section>

              <aside className="h-fit rounded-3xl border border-[#e7ebe4] bg-white p-5 shadow-sm">
                <h2 className="font-semibold">Itens da sacola</h2>
                <ul className="mt-4 divide-y divide-[#eef1eb]">
                  {entries.map(({ product, quantity }) => (
                    <li
                      className="flex justify-between gap-3 py-3 text-sm"
                      key={product.id}
                    >
                      <span className="text-[#52655a]">
                        {product.name}
                        <span className="ml-1 text-[#87938a]">× {quantity}</span>
                      </span>
                      <span className="shrink-0 font-medium">
                        {formatCurrency(product.price * quantity)}
                      </span>
                    </li>
                  ))}
                </ul>
                <p className="mt-4 border-t border-[#eef1eb] pt-4 text-xs leading-5 text-[#87938a]">
                  Valores exibidos são estimativas. O servidor confirma preço, disponibilidade e total ao registrar o pedido.
                </p>
              </aside>
            </div>
          </>
        )}
      </main>
    </div>
  )
}
