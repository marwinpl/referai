import { Head, Link } from '@inertiajs/react';
import { home } from '@/routes';

export default function Terms() {
    return (
        <>
            <Head title="Regulamin" />
            <div className="mx-auto max-w-2xl px-6 py-12 text-[#1b1b18] dark:text-[#EDEDEC]">
                <Link href={home()} className="text-sm underline">
                    &larr; Strona główna
                </Link>

                <h1 className="mt-6 text-2xl font-semibold">Regulamin</h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    Wersja robocza, ostatnia aktualizacja: 21.09.2026. To nie
                    jest porada prawna — treść zostanie sfinalizowana przed
                    startem (Faza 6 planu wdrożenia).
                </p>

                <div className="prose prose-neutral mt-8 max-w-none space-y-6 text-sm leading-relaxed dark:prose-invert">
                    <section>
                        <h2 className="text-base font-semibold">
                            Usługodawca
                        </h2>
                        <p>
                            [DO UZUPEŁNIENIA: imię i nazwisko lub nazwa firmy]
                            &mdash; kontakt:{' '}
                            [DO UZUPEŁNIENIA: adres e-mail kontaktowy].
                        </p>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">
                            Czym jest usługa
                        </h2>
                        <p>
                            ReferAI pozwala zarejestrowanym użytkownikom
                            przesyłać krótkie klipy wideo z sytuacji w meczu i
                            otrzymywać automatyczny werdykt (faul / brak faulu
                            / nie da się ocenić) wraz z uzasadnieniem,
                            wygenerowany przez model AI (Gemini API, Google) na
                            podstawie zawężonego wyimka przepisów gry.
                        </p>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">
                            Charakter werdyktu
                        </h2>
                        <p>
                            Werdykt ma charakter pomocniczy i edukacyjny.
                            Nie jest oficjalną decyzją sędziowską ani poradą
                            prawną i nie należy go traktować jako
                            rozstrzygnięcia wiążącego dla jakichkolwiek
                            rozgrywek. Model może się mylić, odmówić oceny
                            (gdy klip jest zbyt długi, nieczytelny lub poza
                            zakresem) lub napotkać błąd usługi.
                        </p>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">
                            Twoje treści
                        </h2>
                        <p>
                            Przesyłając klip, oświadczasz, że masz prawo go
                            udostępnić i przesłać do analizy. Nie przesyłaj
                            materiałów, do których nie masz praw, ani treści
                            naruszających prawo lub dobra osób trzecich.
                            Klipy pozostają Twoją własnością; możesz je usunąć
                            w dowolnym momencie.
                        </p>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">Konto</h2>
                        <p>
                            Odpowiadasz za zachowanie poufności danych
                            logowania. Logowanie możliwe jest hasłem lub przez
                            konto Google. Usługodawca może zawiesić lub usunąć
                            konto w przypadku nadużyć (np. przekroczenia
                            limitów kosztowych ustawionych w celu ochrony
                            usługi, prób naruszenia bezpieczeństwa).
                        </p>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">
                            Dostępność
                        </h2>
                        <p>
                            Usługa świadczona jest w fazie MVP, bez gwarancji
                            nieprzerwanej dostępności. Więcej o przetwarzaniu
                            danych: zobacz{' '}
                            <a href="/privacy" className="underline">
                                politykę prywatności
                            </a>
                            .
                        </p>
                    </section>
                </div>
            </div>
        </>
    );
}
