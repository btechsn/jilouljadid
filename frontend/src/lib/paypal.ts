/** Parité fixe FCFA → euro : PayPal n’accepte pas le XOF, le serveur facture en EUR au même taux. */
export const XOF_PER_EUR = 655.957;

export function paypalEuros(amountXof: number, locale: string): string {
  const euros = Math.max(0.01, Math.round((amountXof / XOF_PER_EUR) * 100) / 100);

  return new Intl.NumberFormat(locale, { style: "currency", currency: "EUR" }).format(euros);
}
