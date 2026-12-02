/** Pays proposés pour le verso de la carte de membre (code ISO + libellé officiel). */
export const CARD_COUNTRIES = [
  { code: "SN", label: "République du Sénégal" },
  { code: "MR", label: "République islamique de Mauritanie" },
  { code: "ML", label: "République du Mali" },
  { code: "GN", label: "République de Guinée" },
  { code: "GW", label: "République de Guinée-Bissau" },
  { code: "GM", label: "République de Gambie" },
  { code: "CI", label: "République de Côte d’Ivoire" },
  { code: "BF", label: "Burkina Faso" },
  { code: "NE", label: "République du Niger" },
  { code: "TG", label: "République togolaise" },
  { code: "BJ", label: "République du Bénin" },
  { code: "GH", label: "République du Ghana" },
  { code: "NG", label: "République fédérale du Nigeria" },
  { code: "CM", label: "République du Cameroun" },
  { code: "GA", label: "République gabonaise" },
  { code: "CG", label: "République du Congo" },
  { code: "CD", label: "République démocratique du Congo" },
  { code: "MA", label: "Royaume du Maroc" },
  { code: "DZ", label: "République algérienne" },
  { code: "TN", label: "République tunisienne" },
  { code: "EG", label: "République arabe d’Égypte" },
  { code: "FR", label: "République française" },
  { code: "BE", label: "Royaume de Belgique" },
  { code: "CH", label: "Confédération suisse" },
  { code: "IT", label: "République italienne" },
  { code: "ES", label: "Royaume d’Espagne" },
  { code: "DE", label: "République fédérale d’Allemagne" },
  { code: "GB", label: "Royaume-Uni" },
  { code: "US", label: "États-Unis d’Amérique" },
  { code: "CA", label: "Canada" },
  { code: "AE", label: "Émirats arabes unis" },
  { code: "SA", label: "Royaume d’Arabie saoudite" },
  { code: "QA", label: "État du Qatar" },
  { code: "TR", label: "République de Türkiye" },
] as const;

export type CardCountryCode = (typeof CARD_COUNTRIES)[number]["code"];

export function cardCountryLabel(code: string | null | undefined): string {
  const normalized = (code || "SN").toUpperCase();
  return CARD_COUNTRIES.find((c) => c.code === normalized)?.label ?? "République du Sénégal";
}

export function cardFlagUrl(code: string | null | undefined): string {
  const normalized = (code || "SN").toLowerCase();
  return `https://flagcdn.com/w640/${normalized}.png`;
}
