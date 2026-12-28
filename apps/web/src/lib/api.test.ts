import { afterEach, describe, expect, it, vi } from 'vitest'
import { apiRequestTimeoutMs, requestJson } from './api'

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('requestJson', () => {
  it('aborts a request that exceeds the API timeout and reports a useful message', async () => {
    vi.useFakeTimers()
    vi.stubGlobal(
      'fetch',
      vi.fn(
        (_input: RequestInfo | URL, init?: RequestInit) =>
          new Promise<Response>((_resolve, reject) => {
            init?.signal?.addEventListener('abort', () => {
              reject(new DOMException('The request was aborted.', 'AbortError'))
            })
          }),
      ),
    )

    const request = requestJson('/health')
    const assertion = expect(request).rejects.toThrow(
      'A API demorou mais de 30 segundos para responder. Tente novamente.',
    )

    await vi.advanceTimersByTimeAsync(apiRequestTimeoutMs)
    await assertion
  })

  it('clears the timeout after a successful response', async () => {
    const clearTimeout = vi.spyOn(window, 'clearTimeout')
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response(JSON.stringify({ status: 'ok' }), {
          headers: { 'Content-Type': 'application/json' },
        }),
      ),
    )

    await expect(requestJson<{ status: string }>('/health')).resolves.toEqual({
      status: 'ok',
    })
    expect(clearTimeout).toHaveBeenCalledOnce()
  })
})
