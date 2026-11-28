interface WpI18n {
  __: (text: string, domain: string) => string;
  sprintf: (format: string, ...args: unknown[]) => string;
}

function i18n(): WpI18n | undefined {
  return (window as unknown as { wp?: { i18n?: WpI18n } }).wp?.i18n;
}

/** WordPress's `__()` (script translations of the `lwdispatch-checkout` handle); the text itself without it. */
export function __(text: string, domain: 'logicweft-dispatch'): string {
  return i18n()?.__(text, domain) ?? text;
}

/** `%s` / `%d` replacement in order, like WordPress's sprintf. */
export function sprintf(format: string, ...args: Array<string | number>): string {
  const wp = i18n();
  if (wp) return wp.sprintf(format, ...args);
  let i = 0;
  return format.replace(/%[sd]/g, () => String(args[i++] ?? ''));
}
