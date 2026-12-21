import { formatCurrency } from '../../lib/currency'

const orderStatusLabels: Record<string, string> = {
  cancelled: 'Cancelado',
  completed: 'Concluído',
  confirmed: 'Confirmado',
  preparing: 'Em preparação',
  ready: 'Pronto',
}

export function currencyLabel(value: string): string {
  const amount = Number(value)
  return Number.isFinite(amount) ? formatCurrency(amount) : '—'
}

export function quantityLabel(value: string): string {
  const amount = Number(value)
  return Number.isFinite(amount)
    ? new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 3 }).format(amount)
    : value
}

export function dateLabel(value: string): string {
  const date = new Date(value)
  return Number.isNaN(date.valueOf())
    ? value
    : date.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })
}

export function statusLabel(status: string): string {
  return orderStatusLabels[status] ?? status
}
