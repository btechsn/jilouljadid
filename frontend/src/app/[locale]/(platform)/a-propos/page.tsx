import { redirect } from "next/navigation";

/** Ancienne URL : Accueil remplace À propos. */
export default async function Page({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  redirect(`/${locale}/accueil`);
}
