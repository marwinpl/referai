import { Head, Link } from '@inertiajs/react';
import { ClipboardCheck, Sparkles, Upload } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { VarRobotIllustration } from '@/components/var-robot-illustration';
import { login, register } from '@/routes';

const STEPS = [
    {
        icon: Upload,
        label: 'Wgraj klip',
        description: 'Wgraj krótki klip wideo spornej akcji z boiska.',
    },
    {
        icon: Sparkles,
        label: 'Analiza AI',
        description: 'Model AI analizuje klip względem przepisów gry.',
    },
    {
        icon: ClipboardCheck,
        label: 'Werdykt i uzasadnienie',
        description: 'Otrzymujesz werdykt wraz z tekstowym uzasadnieniem.',
    },
];

export default function Welcome() {
    return (
        <>
            <Head title="ReferAI — VAR dla amatorów" />
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="w-full px-6 py-6 lg:px-12">
                    <nav className="flex items-center justify-between">
                        <div className="flex items-center gap-2">
                            <AppLogoIcon className="size-10" />
                            <span className="font-medium">ReferAI</span>
                        </div>
                        <div className="flex items-center gap-4">
                            <Button variant="ghost" asChild>
                                <Link href={login()}>Zaloguj się</Link>
                            </Button>
                            <Button asChild>
                                <Link href={register()}>Zarejestruj się</Link>
                            </Button>
                        </div>
                    </nav>
                </header>

                <main className="flex flex-1 items-center px-6 py-12 lg:px-12">
                    <div className="mx-auto grid w-full max-w-6xl gap-12 lg:grid-cols-2 lg:items-center lg:gap-16">
                        <div className="flex flex-col gap-6">
                            <h1 className="text-4xl font-semibold tracking-tight lg:text-5xl">
                                Twój błyskawiczny VAR na boisku amatorskim
                            </h1>
                            <p className="text-lg text-muted-foreground">
                                Grasz towarzysko albo w nieformalnej lidze, bez
                                dostępu do sędziego? Wgraj krótki klip spornej
                                akcji i w czasie rzędu kilkunastu sekund
                                otrzymaj werdykt — faul kontaktowy albo nie —
                                wraz z tekstowym uzasadnieniem odwołującym się
                                do przepisów gry.
                            </p>
                            <div className="flex flex-wrap gap-4">
                                <Button size="lg" asChild>
                                    <Link href={register()}>
                                        Zarejestruj się
                                    </Link>
                                </Button>
                                <Button size="lg" variant="outline" asChild>
                                    <Link href={login()}>Zaloguj się</Link>
                                </Button>
                            </div>
                        </div>

                        <Card>
                            <CardContent className="flex flex-col gap-6">
                                {STEPS.map((step) => {
                                    const Icon = step.icon;

                                    return (
                                        <div
                                            key={step.label}
                                            className="flex items-start gap-4"
                                        >
                                            <div className="flex size-10 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground">
                                                <Icon className="size-5" />
                                            </div>
                                            <div className="flex flex-col gap-1">
                                                <span className="font-medium">
                                                    {step.label}
                                                </span>
                                                <span className="text-sm text-muted-foreground">
                                                    {step.description}
                                                </span>
                                            </div>
                                        </div>
                                    );
                                })}
                            </CardContent>
                        </Card>
                    </div>
                </main>

                <VarRobotIllustration className="opacity-20 dark:opacity-35" />
            </div>
        </>
    );
}
