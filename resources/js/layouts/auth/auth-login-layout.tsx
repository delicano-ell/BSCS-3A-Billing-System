import AppLogoIcon from '@/components/app-logo-icon';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';

type Props = {
    children: React.ReactNode;
    title: string;
    description: string;
};

export default function AuthLoginLayout({ children, title, description }: Props) {
    const { name } = usePage<SharedData>().props;

    return (
        <div className="bg-background text-foreground flex min-h-svh flex-col p-4 sm:p-8">
            <header className="mx-auto flex w-full max-w-5xl justify-end">
                <Link href={route('home')} className="text-sm underline-offset-4 hover:underline">
                    Home
                </Link>
            </header>

            <main className="flex flex-1 items-center justify-center py-8">
                <section className="bg-card grid w-full max-w-4xl overflow-hidden rounded-xl border shadow-sm md:min-h-[380px] md:grid-cols-[minmax(0,1.05fr)_minmax(0,0.95fr)]">
                    <div className="flex items-center p-6 sm:p-10 lg:p-12">
                        <div className="w-full max-w-sm space-y-6">
                            <div className="space-y-2">
                                <h1 className="text-xl font-semibold">{title}</h1>
                                <p className="text-muted-foreground text-sm">{description}</p>
                            </div>
                            {children}
                        </div>
                    </div>

                    <div className="flex min-h-56 flex-col items-center justify-center gap-4 bg-[#fff2f2] p-8 text-center text-[#f53003]">
                        <AppLogoIcon className="size-14" aria-hidden="true" />
                        <span className="text-xl font-semibold">{name}</span>
                    </div>
                </section>
            </main>
        </div>
    );
}
