import { getTranslations } from "next-intl/server";

export default async function Home() {
  const t = await getTranslations();

  return (
    <main className="flex min-h-screen items-center justify-center p-6">
      <section className="max-w-xl space-y-4 text-center">
        <h1 className="text-3xl font-semibold">{t("App.name")}</h1>
        <p className="text-lg text-neutral-600">{t("App.tagline")}</p>
        <p className="inline-block rounded-full bg-amber-100 px-3 py-1 text-sm text-amber-900">
          {t("Home.status")}
        </p>
        <p className="text-neutral-500">{t("Home.description")}</p>
      </section>
    </main>
  );
}
