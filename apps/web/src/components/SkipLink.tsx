import { useEffect } from 'react'

type SkipLinkProps = {
  focusMainOnMount?: boolean
}

export function SkipLink({ focusMainOnMount = false }: SkipLinkProps) {
  useEffect(() => {
    if (focusMainOnMount) {
      document.getElementById('main-content')?.focus()
    }
  }, [focusMainOnMount])

  return (
    <a className="skip-link" href="#main-content" tabIndex={0}>
      Pular para o conteúdo principal
    </a>
  )
}
