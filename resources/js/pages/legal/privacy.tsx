import { Head, Link } from '@inertiajs/react';
import { home } from '@/routes';

export default function Privacy() {
    return (
        <>
            <Head title="Polityka prywatności" />
            <div className="mx-auto max-w-2xl px-6 py-12 text-[#1b1b18] dark:text-[#EDEDEC]">
                <Link href={home()} className="text-sm underline">
                    &larr; Strona główna
                </Link>

                <h1 className="mt-6 text-2xl font-semibold">
                    Polityka prywatności
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    Wersja robocza, ostatnia aktualizacja: 21.09.2026. To nie
                    jest porada prawna — treść zostanie sfinalizowana przed
                    startem (Faza 6 planu wdrożenia).
                </p>

                <div className="prose prose-neutral mt-8 max-w-none space-y-6 text-sm leading-relaxed dark:prose-invert">
                    <section>
                        <h2 className="text-base font-semibold">
                            Administrator danych
                        </h2>
                        <p>
                            [DO UZUPEŁNIENIA: imię i nazwisko lub nazwa firmy
                            administratora] &mdash; kontakt:{' '}
                            [DO UZUPEŁNIENIA: adres e-mail kontaktowy].
                        </p>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">
                            Jakie dane zbieramy
                        </h2>
                        <ul className="list-disc pl-5">
                            <li>
                                Dane konta: imię, adres e-mail oraz — jeśli
                                logujesz się hasłem — jego zahaszowana
                                wartość. Jeśli logujesz się przez Google,
                                przechowujemy identyfikator konta Google
                                powiązany z Twoim adresem e-mail.
                            </li>
                            <li>
                                Klipy wideo, które przesyłasz do analizy, oraz
                                wynik analizy (werdykt, uzasadnienie).
                            </li>
                            <li>
                                Standardowe logi techniczne (adres IP, znaczniki
                                czasu żądań) potrzebne do działania i
                                bezpieczeństwa usługi.
                            </li>
                        </ul>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">
                            Jak przetwarzamy klipy
                        </h2>
                        <p>
                            Przesłany klip jest wysyłany do Gemini API (Google)
                            wyłącznie w celu wygenerowania werdyktu. Korzystamy
                            z płatnego poziomu Gemini API — w przeciwieństwie do
                            darmowego poziomu, Google nie wykorzystuje tych
                            danych do trenowania swoich modeli ani nie poddaje
                            ich ręcznej weryzie przez pracowników Google. Klip
                            jest przechowywany na naszym serwerze (Railway) tak
                            długo, jak długo istnieje Twoje konto lub folder,
                            do którego należy; możesz go usunąć w dowolnym
                            momencie.
                        </p>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">
                            Hosting i podmioty przetwarzające
                        </h2>
                        <ul className="list-disc pl-5">
                            <li>
                                <strong>Railway</strong> — hosting aplikacji,
                                bazy danych i plików wideo.
                            </li>
                            <li>
                                <strong>Google (Gemini API, Google OAuth)</strong>{' '}
                                — analiza klipów oraz, opcjonalnie, logowanie.
                            </li>
                        </ul>
                    </section>

                    <section>
                        <h2 className="text-base font-semibold">
                            Twoje prawa
                        </h2>
                        <p>
                            Możesz w każdej chwili poprosić o wgląd, poprawę
                            lub usunięcie swoich danych, w tym konta i
                            wszystkich powiązanych klipów. Napisz na adres
                            kontaktowy podany wyżej.
                        </p>
                    </section>
                </div>
            </div>
        </>
    );
}
