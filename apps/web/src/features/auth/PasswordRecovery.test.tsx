import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { PasswordRecoveryForm, PasswordResetPage } from './PasswordRecovery'

afterEach(() => {
  vi.unstubAllGlobals()
  window.history.replaceState(null, '', '/')
})

describe('password recovery', () => {
  it('requests a reset link and shows the generic confirmation', async () => {
    const user = userEvent.setup()
    const fetchMock = vi.fn(async () => ({
      json: async () => ({
        message: 'Se houver uma conta com este endereço, enviaremos um link para redefinir a senha.',
      }),
      ok: true,
      status: 200,
    }) as Response)
    vi.stubGlobal('fetch', fetchMock)

    render(
      <PasswordRecoveryForm
        initialEmail="ada@example.test"
        onCancel={vi.fn()}
      />,
    )

    await user.click(screen.getByRole('button', { name: 'Enviar link de recuperação' }))

    expect(await screen.findByRole('status')).toHaveTextContent(
      'Se houver uma conta com este endereço, enviaremos um link para redefinir a senha.',
    )
    expect(fetchMock).toHaveBeenCalledWith(
      expect.stringContaining('/auth/forgot-password'),
      expect.objectContaining({
        method: 'POST',
        body: JSON.stringify({ email: 'ada@example.test' }),
      }),
    )
  })

  it('shows an explicit error when email recovery is not configured', async () => {
    const user = userEvent.setup()
    const fetchMock = vi.fn(async () => ({
      json: async () => ({
        message: 'A recuperação por e-mail está temporariamente indisponível.',
      }),
      ok: false,
      status: 503,
    }) as Response)
    vi.stubGlobal('fetch', fetchMock)

    render(
      <PasswordRecoveryForm
        initialEmail="ada@example.test"
        onCancel={vi.fn()}
      />,
    )

    await user.click(screen.getByRole('button', { name: 'Enviar link de recuperação' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'A recuperação por e-mail está temporariamente indisponível.',
    )
    expect(screen.queryByRole('status')).not.toBeInTheDocument()
  })

  it('submits the token and confirmed password, then clears reset parameters', async () => {
    const user = userEvent.setup()
    const fetchMock = vi.fn(async () => ({
      json: async () => ({
        message: 'Senha redefinida com sucesso. Faça login novamente.',
      }),
      ok: true,
      status: 200,
    }) as Response)
    vi.stubGlobal('fetch', fetchMock)
    window.history.replaceState(
      null,
      '',
      '/?email=ada%40example.test&token=one-time-token',
    )

    render(
      <PasswordResetPage
        email="ada@example.test"
        onBack={vi.fn()}
        token="one-time-token"
      />,
    )

    await user.type(screen.getByLabelText('Nova senha'), 'NewStrongPassword2026')
    await user.type(
      screen.getByLabelText('Confirme a nova senha'),
      'NewStrongPassword2026',
    )
    await user.click(screen.getByRole('button', { name: 'Redefinir senha' }))

    expect(await screen.findByRole('heading', { name: 'Senha redefinida' })).toBeVisible()
    expect(await screen.findByRole('status')).toHaveTextContent(
      'Senha redefinida com sucesso. Faça login novamente.',
    )
    expect(window.location.search).toBe('')
    expect(fetchMock).toHaveBeenCalledWith(
      expect.stringContaining('/auth/reset-password'),
      expect.objectContaining({
        method: 'POST',
        body: JSON.stringify({
          email: 'ada@example.test',
          token: 'one-time-token',
          password: 'NewStrongPassword2026',
          password_confirmation: 'NewStrongPassword2026',
        }),
      }),
    )
  })
})
