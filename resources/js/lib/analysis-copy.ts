// Single source of truth for analysis outcome copy, shared by
// `pages/analyses/show.tsx` and `pages/analyses/index.tsx` so they stop each
// maintaining their own partial, diverging switch statements.

export function cannotAssessMessage(reason: string | null): string {
    switch (reason) {
        case 'too_long':
            return 'Klip jest za długi lub nieczytelny, aby można było go ocenić.';
        case 'out_of_scope':
            return 'Klip nie pokazuje sytuacji objętej przepisami o faulach kontaktowych.';
        case 'no_contact_visible':
            return 'Spornego kontaktu nie widać w kadrze.';
        case 'unclear':
            // `unclear` is deliberately generic: it covers both a real
            // Gemini `blockReason`/`SAFETY` block and a legacy (pre-this-plan)
            // "model wasn't sure" row, and the two aren't distinguishable
            // from `cannot_assess_reason` alone.
            return 'Treść została automatycznie zablokowana lub nie dało się jej ocenić.';
        default:
            return 'Nie udało się ocenić tego klipu.';
    }
}

export function failureMessage(errorCode: string | null): string {
    switch (errorCode) {
        case 'interrupted':
            return 'Analiza została przerwana, spróbuj ponownie.';
        case 'rate_limited':
        case 'daily_cap_exceeded':
            return 'Limit analiz wyczerpany, spróbuj ponownie później.';
        case 'gemini_unavailable':
            return 'Nie udało się połączyć z usługą AI — spróbuj wgrać klip ponownie za chwilę.';
        case 'gemini_invalid_response':
            return 'Model AI zwrócił nieprawidłową odpowiedź i nie mógł wydać werdyktu. Zgłoszono do zespołu — spróbuj wgrać klip jeszcze raz.';
        default:
            return 'Wystąpił błąd analizy.';
    }
}

export const LOW_CONFIDENCE_THRESHOLD = 0.5;

export function formatConfidencePercent(
    confidence: string | null,
): string | null {
    if (confidence === null) {
        return null;
    }

    return `${Math.round(Number(confidence) * 100)}%`;
}

export function isLowConfidence(confidence: string | null): boolean {
    if (confidence === null) {
        return false;
    }

    return Number(confidence) < LOW_CONFIDENCE_THRESHOLD;
}
