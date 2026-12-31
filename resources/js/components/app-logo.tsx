import { SapiusIsotype, SapiusWordmark } from '@/components/public/SapiusLogo';

interface AppLogoProps {
    variant?: 'sidebar' | 'header';
}

export default function AppLogo({ variant = 'sidebar' }: AppLogoProps) {
    if (variant === 'header') {
        return (
            <div className="flex items-center">
                <SapiusWordmark variant="dark" size="md" className="h-7 dark:hidden" />
                <SapiusWordmark variant="light" size="md" className="hidden h-7 dark:block" />
            </div>
        );
    }

    return (
        <>
            <div className="flex items-center px-1 group-data-[collapsible=icon]:hidden">
                <SapiusWordmark variant="light" size="md" className="h-7" />
            </div>
            <div className="hidden size-8 items-center justify-center group-data-[collapsible=icon]:flex">
                <SapiusIsotype variant="light" size="sm" className="h-5" />
            </div>
        </>
    );
}
