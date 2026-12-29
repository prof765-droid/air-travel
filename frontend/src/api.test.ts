import { afterEach, expect, test, vi } from 'vitest'
import { ApiError, request } from './api'

afterEach(() => {
  vi.unstubAllGlobals()
})

test('request forwards the options and accepts 204 without parsing JSON', async () => {
  const http = vi.fn().mockResolvedValue(new Response(null, { status: 204 }))
  vi.stubGlobal('fetch', http)
  await expect(request<void>('/api/test', { method: 'PUT' })).resolves.toBeUndefined()
  expect(http).toHaveBeenCalledWith('/api/test', { method: 'PUT' })
})

test('ApiError preserves the HTTP status and the code from the server', async () => {
  vi.stubGlobal('fetch', async () => Response.json({ code: 'invalid_filter' }, { status: 400 }))
  const response = request('/api/flights')
  await expect(response).rejects.toBeInstanceOf(ApiError)
  await expect(response).rejects.toMatchObject({ status: 400, code: 'invalid_filter' })
})

test('a non-JSON error still carries its HTTP status', async () => {
  vi.stubGlobal('fetch', async () => new Response('Bad gateway', { status: 502 }))
  await expect(request('/api/cities')).rejects.toMatchObject({ status: 502 })
})
