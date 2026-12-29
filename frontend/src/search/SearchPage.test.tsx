import '@testing-library/jest-dom/vitest'
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import { SearchPage } from './SearchPage'

const ankara = { id: '936f4c4b-d248-41a7-bec8-94824e539b11', name: 'Анкара' }
const belgrade = { id: 'a1b6d7fb-3ebf-494c-886c-c549718c7975', name: 'Белград' }
const moscow = { id: 'caf35aab-0ae2-4cfe-89f8-d8d23c55f0bb', name: 'Москва' }
const flight = {
  flightId: '19e4f12a-7691-4fbf-b99e-d2c449ad8bb2',
  airline: 'Перевозчик А',
  departureAt: '2026-07-02T00:30:00+02:00',
  arrivalAt: '2026-07-02T03:00:00+03:00',
  availableSeats: 3,
  priceFrom: 100,
}

const http = vi.fn<typeof fetch>()

beforeEach(() => {
  vi.stubGlobal('fetch', http)
})

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
  http.mockReset()
})

async function openSearch() {
  http.mockResolvedValueOnce(Response.json([ankara, belgrade, moscow]))
  const user = userEvent.setup()
  render(<SearchPage />)
  const from = screen.getByRole('combobox', { name: 'Откуда' })
  const to = screen.getByRole('combobox', { name: 'Куда' })
  await within(from).findByRole('option', { name: 'Белград' })
  await user.selectOptions(from, 'Белград')
  await user.selectOptions(to, 'Москва')
  fireEvent.change(screen.getByLabelText('Дата вылета'), { target: { value: '2026-07-02' } })
  const seats = screen.getByRole('spinbutton', { name: 'Количество мест' })
  const submit = () => user.click(screen.getByRole('button', { name: 'Найти' }))
  return { user, from, to, seats, submit }
}

test('searchForThree sends city IDs and shows each offer in API order at the single ticket price', async () => {
  const { user, seats, submit } = await openSearch()
  await user.clear(seats)
  await user.type(seats, '3')
  http.mockResolvedValueOnce(Response.json([flight, {
    ...flight,
    flightId: '2bf2b4da-f713-4cff-910e-f4ce37812d2e',
    airline: 'Перевозчик Б',
    arrivalAt: '2026-07-02T04:30:00+03:00',
    availableSeats: 180,
    priceFrom: 140,
  }]))
  await submit()

  expect(http.mock.calls[0][0]).toBe('/api/cities')
  const url = new URL(String(http.mock.calls[1][0]), location.origin)
  expect(url.pathname).toBe('/api/flights')
  expect(Object.fromEntries(url.searchParams)).toEqual({
    from: belgrade.id, to: moscow.id, date: '2026-07-02', seats: '3',
  })
  const rows = await screen.findAllByRole('listitem')
  expect(rows).toHaveLength(2)
  expect(within(rows[0]).getByText('Перевозчик А')).toBeVisible()
  expect(within(rows[0]).getByText('В пути 1 ч 30 мин')).toBeVisible()
  expect(within(rows[0]).getByText('3 свободных места')).toBeVisible()
  expect(within(rows[0]).getByText('от 100 USD за билет')).toBeVisible()
  expect(within(rows[1]).getByText('Перевозчик Б')).toBeVisible()
  expect(within(rows[1]).getByText('В пути 3 ч')).toBeVisible()
  expect(within(rows[1]).getByText('180 свободных мест')).toBeVisible()
  expect(within(rows[1]).getByText('от 140 USD за билет')).toBeVisible()
})

test.each(['3.0', '3e0'])('sends %s seats as a whole number in the API format', async value => {
  const { seats, submit } = await openSearch()
  fireEvent.change(seats, { target: { value } })
  http.mockResolvedValueOnce(Response.json([flight]))
  await submit()
  const query = new URL(String(http.mock.calls[1][0]), location.origin).searchParams
  expect(query.get('seats')).toBe('3')
})

test('localTimes keeps the departure and arrival clocks in their own cities', async () => {
  const { submit } = await openSearch()
  http.mockResolvedValueOnce(Response.json([flight]))
  await submit()
  expect(await screen.findByText(/00:30.*03:00/)).toBeVisible()
})

test('nextDayArrival shows the arrival date in Moscow after a late departure from Belgrade', async () => {
  const { submit } = await openSearch()
  http.mockResolvedValueOnce(Response.json([{
    ...flight, departureAt: '2026-07-02T22:00:00+02:00', arrivalAt: '2026-07-03T00:30:00+03:00',
  }]))
  await submit()
  expect(await screen.findByText(/22:00.*00:30/)).toBeVisible()
  expect(screen.getByText('В пути 1 ч 30 мин')).toBeVisible()
  expect(screen.getByText(/3 июля/)).toBeVisible()
})

test('a short flight can land earlier by the local clock', async () => {
  const { user, submit } = await openSearch()
  await user.click(screen.getByRole('button', { name: /поменять города/i }))
  http.mockResolvedValueOnce(Response.json([{
    ...flight, departureAt: '2026-07-02T09:00:00+03:00', arrivalAt: '2026-07-02T08:45:00+02:00',
  }]))
  await submit()
  expect(await screen.findByText(/09:00.*08:45/)).toBeVisible()
  expect(screen.getByText('В пути 45 мин')).toBeVisible()
})

test('latestSearchWins when the first response arrives after an empty second response', async () => {
  const { user, seats, submit } = await openSearch()
  let finishFirst!: (response: Response) => void
  http.mockReturnValueOnce(new Promise(resolve => { finishFirst = resolve }))
  await submit()
  expect(screen.getByText(/ищем рейсы/i)).toBeVisible()

  await user.clear(seats)
  await user.type(seats, '181')
  http.mockResolvedValueOnce(Response.json([]))
  await submit()
  expect(await screen.findByText(/выберите другую дату/i)).toBeVisible()

  await act(async () => finishFirst(Response.json([flight])))
  expect(screen.getByText(/выберите другую дату/i)).toBeVisible()
  expect(screen.queryByText(flight.airline)).toBeNull()
})

test('a late failure cannot replace the results of a repeated search', async () => {
  const { submit } = await openSearch()
  let failFirst!: (error: Error) => void
  http.mockReturnValueOnce(new Promise((_, reject) => { failFirst = reject }))
  await submit()
  http.mockResolvedValueOnce(Response.json([flight]))
  await submit()
  await act(async () => failFirst(new TypeError('Network error')))
  expect(screen.getByText(flight.airline)).toBeVisible()
  expect(screen.queryByRole('alert')).toBeNull()
})

test('changing direction clears old offers and sends the reversed route', async () => {
  const { user, submit } = await openSearch()
  http.mockResolvedValueOnce(Response.json([flight]))
  await submit()
  expect(await screen.findByText(flight.airline)).toBeVisible()
  await user.click(screen.getByRole('button', { name: /поменять города/i }))
  expect(screen.queryByText(flight.airline)).toBeNull()
  http.mockResolvedValueOnce(Response.json([]))
  await submit()
  const query = new URL(String(http.mock.calls[2][0]), location.origin).searchParams
  expect(query.get('from')).toBe(moscow.id)
  expect(query.get('to')).toBe(belgrade.id)
})

test('identical cities require a different destination before a flight request', async () => {
  const { user, to, submit } = await openSearch()
  await user.selectOptions(to, 'Белград')
  await submit()
  expect(screen.getByRole('alert')).toHaveTextContent(/разные города/i)
  expect(http).toHaveBeenCalledTimes(1)
})

test('invalid filters and service errors are distinct from no flights, and search can be retried', async () => {
  const { submit } = await openSearch()
  http.mockResolvedValueOnce(Response.json({ code: 'invalid_filter' }, { status: 400 }))
  await submit()
  expect(await screen.findByRole('alert')).toHaveTextContent(/проверьте/i)
  http.mockResolvedValueOnce(new Response(null, { status: 503 }))
  await submit()
  expect(screen.getByRole('alert')).toHaveTextContent(/не удалось/i)
  expect(screen.queryByText(/выберите другую дату/i)).toBeNull()
  http.mockResolvedValueOnce(Response.json([{ ...flight, availableSeats: 1 }]))
  await submit()
  expect(await screen.findByText('1 свободное место')).toBeVisible()
  expect(screen.queryByRole('alert')).toBeNull()
})

test('city loading errors allow a retry before searching', async () => {
  http.mockRejectedValueOnce(new TypeError('Network error'))
  render(<SearchPage />)
  expect(await screen.findByRole('alert')).toHaveTextContent(/загрузить города/i)
  expect(screen.getByRole('button', { name: 'Найти' })).toBeDisabled()
  http.mockResolvedValueOnce(Response.json([ankara, moscow]))
  await userEvent.click(screen.getByRole('button', { name: /повторить/i }))
  expect(await screen.findAllByRole('option', { name: 'Москва' })).toHaveLength(2)
  expect(screen.queryByRole('alert')).toBeNull()
})

test('an empty city list explains why search is unavailable', async () => {
  http.mockResolvedValueOnce(Response.json([]))
  render(<SearchPage />)
  expect(await screen.findByText(/нет городов/i)).toBeVisible()
  expect(screen.getByRole('button', { name: 'Найти' })).toBeDisabled()
})
