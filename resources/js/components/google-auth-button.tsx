import { redirect } from '@/routes/auth/google';
import { Button } from '@/components/ui/button';
import GoogleIcon from '@/components/google-icon';

export default function GoogleAuthButton() {
    return (
        <Button
            variant="outline"
            className="w-full"
            asChild
            data-test="google-login-button"
        >
            <a href={redirect.url()}>
                <GoogleIcon className="size-4" />
                Continue with Google
            </a>
        </Button>
    );
}
