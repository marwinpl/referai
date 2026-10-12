import type { ImgHTMLAttributes } from 'react';
import logoUrl from '../../images/logo.png';

/**
 * The robot-referee badge mascot (resources/images/logo.png — a
 * background-removed, cropped crop of the designer-supplied
 * resources/images/logo.jpeg). It's a self-contained circular badge with
 * its own dark navy fill and ring, so callers shouldn't wrap it in another
 * background box the way the old flat vector mark needed.
 */
export default function AppLogoIcon(
    props: ImgHTMLAttributes<HTMLImageElement>,
) {
    return <img {...props} src={logoUrl} alt="" />;
}
