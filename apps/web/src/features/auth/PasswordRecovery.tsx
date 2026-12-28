import { useState, type FormEvent } from 'react'
import { ArrowLeft, KeyRound } from 'lucide-react'
import { requestJson } from '../../lib/api'
import { SkipLink } from '../../components/SkipLink'

type PasswordRecoveryFormProps = {
  initialEmail: string
  onCancel: () => void
}

type PasswordResetPageProps = {
  email: string
  token: string
  onBack: () => void
}

type MessageResponse = {
  message: string
}

export function PasswordRecoveryForm({
  initialEmail,
  onCancel,
}: PasswordRecoveryFormProps) {
  const [email, setEmail] = useState(initialEmail)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setMessage('')
    setIsSubmitting(true)

    try {
      const response = await requestJson<MessageResponse>('/auth/forgot-password', {
        method: 'POST',
        body: { email },
      })
      setMessage(response.message)
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível solicitar a recuperação da senha.',
      )
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <section aria-labelledby="password-recovery-heading">
      <div className="mb-6 flex items-start gap-3">
        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#edf4eb] text-[#4d8c5f]">
          <KeyRound aria-hidden="true" size={20} />
        </span>
        <div>
          <h2 className="text-lg font-semibold" id="password-recovery-heading">
            Recuperar senha
          </h2>
          <p className="mt-1 text-sm leading-5 text-[#78877c]">
            Informe seu e-mail. Se houver uma conta, enviaremos um link para redefinir a senha.
          </p>
        </div>
      </div>

      {error && (
        <p
          className="mb-4 rounded-xl border border-[#e8b8b2] bg-[#fff4f2] px-4 py-3 text-sm text-[#8b3d34]"
          role="alert"
        >
          {error}
        </p>
      )}
      {message && (
        <p
          className="mb-4 rounded-xl border border-[#cbd8cc] bg-[#f5faf4] px-4 py-3 text-sm text-[#285c45]"
          role="status"
        >
          {message}
        </p>
      )}

      <form className="space-y-4" onSubmit={(event) => void handleSubmit(event)}>
        <label className="block text-sm font-medium text-[#52655a]">
          E-mail
          <input
            autoComplete="email"
            className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
            onChange={(event) => {
              setEmail(event.target.value)
              setMessage('')
              setError('')
            }}
            required
            type="email"
            value={email}
          />
        </label>
        <button
          className="w-full rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60"
          disabled={isSubmitting}
          type="submit"
        >
          {isSubmitting ? 'Enviando…' : 'Enviar link de recuperação'}
        </button>
      </form>

      <button
        className="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-[#52655a] transition hover:text-[#285c45]"
        onClick={onCancel}
        type="button"
      >
        <ArrowLeft aria-hidden="true" size={16} />
        Voltar para entrar
      </button>
    </section>
  )
}

export function PasswordResetPage({
  email: initialEmail,
  token,
  onBack,
}: PasswordResetPageProps) {
  const [email, setEmail] = useState(initialEmail)
  const [password, setPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [error, setError] = useState('')
  const [successMessage, setSuccessMessage] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [isComplete, setIsComplete] = useState(false)

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setIsSubmitting(true)

    try {
      const response = await requestJson<MessageResponse>('/auth/reset-password', {
        method: 'POST',
        body: {
          email,
          token,
          password,
          password_confirmation: passwordConfirmation,
        },
      })
      const url = new URL(window.location.href)
      url.searchParams.delete('token')
      url.searchParams.delete('email')
      window.history.replaceState(null, '', `${url.pathname}${url.search}${url.hash}`)
      setPassword('')
      setPasswordConfirmation('')
      setIsComplete(true)
      setSuccessMessage(response.message)
    } catch (requestError) {
      setError(
        requestError instanceof Error
          ? requestError.message
          : 'Não foi possível redefinir a senha.',
      )
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <>
      <SkipLink focusMainOnMount />
      <main className="flex min-h-screen items-center justify-center bg-[#f7f8f3] px-4 py-10 text-[#18362b]" id="main-content" tabIndex={-1}>
      <section className="w-full max-w-xl rounded-3xl border border-[#e7ebe4] bg-white p-6 shadow-sm sm:p-8">
        {isComplete ? (
          <>
            <h1 className="text-2xl font-semibold">Senha redefinida</h1>
            <p className="mt-3 text-sm leading-6 text-[#68796e]" role="status">
              {successMessage}
            </p>
            <button
              className="mt-6 w-full rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45]"
              onClick={onBack}
              type="button"
            >
              Voltar para o MarketHub
            </button>
          </>
        ) : !token || !email ? (
          <>
            <h1 className="text-2xl font-semibold">Link de recuperação inválido</h1>
            <p className="mt-3 text-sm leading-6 text-[#68796e]">
              Solicite um novo link de recuperação e tente novamente.
            </p>
            <button
              className="mt-6 w-full rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45]"
              onClick={onBack}
              type="button"
            >
              Voltar para o MarketHub
            </button>
          </>
        ) : (
          <>
            <h1 className="text-2xl font-semibold">Redefinir sua senha</h1>
            <p className="mt-2 text-sm leading-6 text-[#78877c]">
              Escolha uma nova senha com pelo menos 12 caracteres.
            </p>

            {error && (
              <p
                className="mt-5 rounded-xl border border-[#e8b8b2] bg-[#fff4f2] px-4 py-3 text-sm text-[#8b3d34]"
                role="alert"
              >
                {error}
              </p>
            )}

            <form
              className="mt-6 space-y-4"
              onSubmit={(event) => void handleSubmit(event)}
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
                Nova senha
                <input
                  autoComplete="new-password"
                  className="mt-1.5 w-full rounded-xl border border-[#dfe7df] px-3.5 py-3 text-sm outline-none transition focus:border-[#70a77a] focus:ring-4 focus:ring-[#70a77a]/10"
                  minLength={12}
                  onChange={(event) => setPassword(event.target.value)}
                  required
                  type="password"
                  value={password}
                />
              </label>
              <label className="block text-sm font-medium text-[#52655a]">
                Confirme a nova senha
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
              <button
                className="w-full rounded-xl bg-[#1c4434] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#285c45] disabled:cursor-not-allowed disabled:opacity-60"
                disabled={isSubmitting}
                type="submit"
              >
                {isSubmitting ? 'Salvando…' : 'Redefinir senha'}
              </button>
            </form>
          </>
        )}
      </section>
      </main>
    </>
  )
}
