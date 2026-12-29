import { useEffect, useRef, useState, type SubmitEvent } from 'react'
import { ArrowRightLeft, ChevronDown, Clock3, Plane, PlaneLanding, PlaneTakeoff, Search, Users } from 'lucide-react'
import { ApiError, request } from '../api'

type City = { id: string; name: string }
type Flight = {
  flightId: string
  airline: string
  departureAt: string
  arrivalAt: string
  availableSeats: number
  priceFrom: number
}

type SearchState =
  | { status: 'idle' | 'loading' }
  | { status: 'error'; message: string }
  | { status: 'ready'; flights: Flight[] }

export function SearchPage(): React.JSX.Element {
  const [cities, setCities] = useState<City[] | 'loading' | 'error'>('loading')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [search, setSearch] = useState<SearchState>({ status: 'idle' })
  const latestRequest = useRef(0)

  useEffect(() => {
    if (cities !== 'loading') return
    const controller = new AbortController()
    request<City[]>('/api/cities', { signal: controller.signal })
      .then(setCities)
      .catch(() => {
        if (!controller.signal.aborted) setCities('error')
      })
    return () => controller.abort()
  }, [cities])

  function clearResults() {
    latestRequest.current++
    setSearch({ status: 'idle' })
  }

  function swapCities() {
    setFrom(to)
    setTo(from)
    clearResults()
  }

  async function findFlights(event: SubmitEvent<HTMLFormElement>) {
    event.preventDefault()
    const requestId = ++latestRequest.current
    if (from === to) {
      setSearch({ status: 'error', message: 'Выберите разные города вылета и прилёта.' })
      return
    }

    const form = new FormData(event.currentTarget)
    const query = new URLSearchParams({
      from,
      to,
      date: String(form.get('date')),
      seats: String(Number(form.get('seats'))),
    })
    setSearch({ status: 'loading' })
    try {
      const flights = await request<Flight[]>(`/api/flights?${query}`)
      if (requestId === latestRequest.current) setSearch({ status: 'ready', flights })
    } catch (error) {
      if (requestId !== latestRequest.current) return
      const message = error instanceof ApiError && error.code === 'invalid_filter'
        ? 'Проверьте города, дату вылета и количество мест.'
        : 'Не удалось найти рейсы. Попробуйте ещё раз.'
      setSearch({ status: 'error', message })
    }
  }

  const options = Array.isArray(cities) ? cities : []
  const canSearch = options.length >= 2

  return (
    <main>
      <header className="sky">
        <div className="brand"><Plane aria-hidden="true" /> Air Travel</div>
        <h1>Поиск авиабилетов</h1>
        <p>Прямые рейсы в одну сторону</p>
      </header>

      <form className="filters" onSubmit={findFlights} onChange={clearResults}>
        <div className="route">
          <label>
            <PlaneTakeoff aria-hidden="true" />
            Откуда
            <select required disabled={!canSearch} value={from} onChange={e => setFrom(e.target.value)}>
              <option value="">Выберите город</option>
              {options.map(city => <option key={city.id} value={city.id}>{city.name}</option>)}
            </select>
            <ChevronDown aria-hidden="true" />
          </label>
          <button type="button" className="swap" aria-label="Поменять города местами"
            disabled={!canSearch || (!from && !to)} onClick={swapCities}>
            <ArrowRightLeft aria-hidden="true" />
          </button>
          <label>
            <PlaneLanding aria-hidden="true" />
            Куда
            <select required disabled={!canSearch} value={to} onChange={e => setTo(e.target.value)}>
              <option value="">Выберите город</option>
              {options.map(city => <option key={city.id} value={city.id}>{city.name}</option>)}
            </select>
            <ChevronDown aria-hidden="true" />
          </label>
        </div>
        <label className="date">
          Дата вылета
          <input type="date" name="date" required />
        </label>
        <label>
          <Users aria-hidden="true" />
          Количество мест
          <input type="number" name="seats" min="1" step="1" defaultValue="1" required />
        </label>
        <button type="submit" disabled={!canSearch}><Search aria-hidden="true" /> Найти</button>
      </form>

      <section className="results" aria-live="polite">
        {canSearch && search.status === 'idle' && (
          <p className="hint"><Clock3 aria-hidden="true" /> Выберите дату по местному времени города вылета.</p>
        )}
        {cities === 'loading' && <p role="status">Загружаем города…</p>}
        {cities === 'error' && <p role="alert">Не удалось загрузить города.{' '}
          <button type="button" onClick={() => setCities('loading')}>Повторить</button>
        </p>}
        {Array.isArray(cities) && !canSearch && <p>Пока нет городов для поиска рейсов.</p>}
        {search.status === 'loading' && <p role="status">Ищем рейсы…</p>}
        {search.status === 'error' && <p role="alert">{search.message}</p>}
        {search.status === 'ready' && (search.flights.length === 0
          ? <p>Подходящих рейсов нет. Выберите другую дату.</p>
          : <FlightList flights={search.flights} />
        )}
      </section>
    </main>
  )
}

// В API оба времени уже местные. Форматируем только календарную часть, без сдвига в зону браузера.
const calendarDate = new Intl.DateTimeFormat('ru', { day: 'numeric', month: 'long', timeZone: 'UTC' })
const plurals = new Intl.PluralRules('ru')

function seatsLabel(count: number) {
  switch (plurals.select(count)) {
    case 'one': return `${count} свободное место`
    case 'few': return `${count} свободных места`
    default: return `${count} свободных мест`
  }
}

function durationLabel(departureAt: string, arrivalAt: string) {
  const totalMinutes = (Date.parse(arrivalAt) - Date.parse(departureAt)) / 60_000
  const hours = Math.floor(totalMinutes / 60)
  const minutes = totalMinutes % 60
  if (hours === 0) return `${minutes} мин`
  if (minutes === 0) return `${hours} ч`
  return `${hours} ч ${minutes} мин`
}

function FlightList({ flights }: { flights: Flight[] }) {
  return (
    <>
      <div className="results-heading">
        <h2>Доступные рейсы</h2>
        <p><Clock3 aria-hidden="true" /> Время местное для каждого города</p>
      </div>
      <ul>
        {flights.map(({ flightId, airline, departureAt, arrivalAt, availableSeats, priceFrom }) => {
          const arrivalDate = arrivalAt.slice(0, 10)
          return (
            <li key={flightId}>
              <div>
                <h3>{airline}</h3>
                <p>{seatsLabel(availableSeats)}</p>
              </div>
              <div>
                <p className="times">
                  {departureAt.slice(11, 16)} <span><Plane aria-label="→" /></span> {arrivalAt.slice(11, 16)}
                </p>
                <p>В пути {durationLabel(departureAt, arrivalAt)}</p>
                {arrivalDate !== departureAt.slice(0, 10) && (
                  <p>Прилёт {calendarDate.format(new Date(arrivalDate))}</p>
                )}
              </div>
              <p className="price">{`от ${priceFrom} USD\nза билет`}</p>
            </li>
          )
        })}
      </ul>
    </>
  )
}
