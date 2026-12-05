import { Link } from '@inertiajs/react';
import { ArrowLeft, Check, Zap } from 'lucide-react';

type Props = {
    children: React.ReactNode;
    title: string;
    description: string;
};

const highlights = ['Customer management', 'Meter readings', 'Bill generation', 'Payment monitoring'];

export default function AuthLoginLayout({ children, title, description }: Props) {
    return (
        <div className="grid min-h-svh bg-white text-[#07103a] lg:grid-cols-[45%_55%]">
            {/* Left: brand panel */}
            <aside className="hidden flex-col justify-between gap-10 bg-[#052a8f] p-12 text-white lg:flex xl:p-16">
                <Link href={route('home')} className="flex items-center gap-3 self-start">
                    <Zap className="size-12 fill-amber-400 text-amber-400" aria-hidden="true" />
                    <span className="flex flex-col">
                        <span className="text-3xl leading-tight font-bold">E-Billing</span>
                        <span className="text-sm text-blue-100">Electrical Billing System</span>
                    </span>
                </Link>

                <div className="max-w-lg space-y-8">
                    <div>
                        <p className="text-4xl leading-tight font-bold xl:text-5xl">
                            Manage Your Electricity Bills <span className="block text-amber-400">With Ease.</span>
                        </p>
                        <p className="mt-4 text-lg text-blue-100">Organized. Reliable. Efficient.</p>
                    </div>
                    <ul className="space-y-4">
                        {highlights.map((item) => (
                            <li key={item} className="flex items-center gap-3">
                                <span className="flex size-6 items-center justify-center rounded-full bg-white/15">
                                    <Check className="size-4 text-amber-400" aria-hidden="true" />
                                </span>
                                {item}
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="text-sm text-blue-100">© {new Date().getFullYear()} E-Billing System. All rights reserved.</p>
            </aside>

            {/* Right: form */}
            <main className="flex flex-col p-5 sm:p-8">
                <Link href={route('home')} className="flex items-center gap-2 self-end text-sm font-semibold text-[#0038b8] hover:underline">
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back to Home
                </Link>

                <div className="flex flex-1 items-center justify-center py-10">
                    <div className="w-full max-w-sm space-y-6">
                        {/* Logo for small screens, where the brand panel is hidden */}
                        <div className="flex items-center gap-3 lg:hidden">
                            <Zap className="size-10 fill-amber-400 text-amber-400" aria-hidden="true" />
                            <span className="flex flex-col">
                                <span className="text-2xl leading-tight font-bold text-[#0038b8]">E-Billing</span>
                                <span className="text-xs">Electrical Billing System</span>
                            </span>
                        </div>
                        <div className="space-y-2">
                            <h1 className="text-2xl font-bold">{title}</h1>
                            <p className="text-sm text-slate-600">{description}</p>
                        </div>
                        {children}
                    </div>
                </div>
            </main>
        </div>
    );
}
