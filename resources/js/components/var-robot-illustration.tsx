import backgroundUrl from '../../images/background.png';
import { cn } from '@/lib/utils';

/**
 * Purely decorative mascot art (a robot referee checking a VAR monitor,
 * pitch-side) — `resources/images/background.png`. Derived from the
 * designer-supplied `background.jpeg`: its left-edge "fade to white" was
 * baked-in white pixels, which looked fine over a light page but either
 * showed a washed-out block or stayed invisible over a dark one. Here
 * that fade is real alpha transparency instead (whiteness → alpha, kept
 * only where it's contiguous with the image border, so white details
 * *inside* the artwork — the VAR screen's UI, pitch lines — stay opaque),
 * so the same file composites correctly over both themes and dark mode
 * can afford a visibly higher opacity than light mode.
 *
 * Anchored to the viewport's bottom-right corner: `welcome.tsx` (more
 * visible) and the authenticated sidebar shell (near-invisible, via a
 * lower `className` opacity override from the caller) both want the same
 * "watermark in the corner" look.
 *
 * `pointer-events-none` so it can never swallow a click meant for real UI
 * underneath or beside it, and `aria-hidden` since it carries no content.
 */
export function VarRobotIllustration({ className }: { className?: string }) {
    return (
        <img
            src={backgroundUrl}
            alt=""
            aria-hidden="true"
            loading="lazy"
            decoding="async"
            fetchPriority="low"
            className={cn(
                'pointer-events-none fixed right-0 bottom-0 z-0 hidden w-[32rem] max-w-[70vw] select-none sm:block lg:w-[40rem]',
                className,
            )}
        />
    );
}
