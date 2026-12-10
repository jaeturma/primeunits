import { usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

const labels: Record<string, string> = {
    google: 'Continue with Google',
    facebook: 'Continue with Facebook',
};

export default function SocialLoginButtons() {
    const providers = (usePage().props.socialProviders ?? []) as string[];

    if (providers.length === 0) {
        return null;
    }

    return (
        <div className="mb-6 grid gap-2">
            {providers.map((provider) => (
                <Button key={provider} variant="outline" asChild>
                    {/* A full page load: OAuth leaves the site. */}
                    <a href={`/auth/${provider}`}>{labels[provider]}</a>
                </Button>
            ))}
            <p className="text-center text-xs text-muted-foreground">
                By continuing you agree to the{' '}
                <a href="/terms" className="underline">
                    Terms
                </a>{' '}
                and{' '}
                <a href="/privacy" className="underline">
                    Privacy Policy
                </a>
                .
            </p>
        </div>
    );
}
