import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, FileText, Gauge, Menu, Rocket, ShieldCheck, Users, Wallet, X, Zap } from 'lucide-react';
import { useState } from 'react';

type WelcomePage = SharedData & { page: 'home' | 'about' };

const features = [
    {
        icon: Users,
        title: 'Customer Management',
        description: 'Add and manage customer information, accounts, and service details with ease.',
    },
    {
        icon: Gauge,
        title: 'Meter Readings',
        description: 'Record meter readings accurately and compute consumption automatically.',
    },
    {
        icon: FileText,
        title: 'Bill Generation',
        description: 'Generate clear and organized electricity bills based on consumption and rates.',
    },
    {
        icon: Wallet,
        title: 'Payment Monitoring',
        description: 'Track payments, balances, and collections in real-time with accurate reports.',
    },
];

const team = [
    {
        name: 'Elizar D. Delicano Jr.',
        role: 'Research, Academic Writing & Technical Documentation',
        photo: '/images/team/elizar-delicano.jpg',
        contributions: [
            'Researched how electricity billing works to write the requirements and the system design.',
            'Wrote most of the project documentation, from the introduction to the conclusion.',
            'Prepared the test cases and the error log entries that record the problems found and how they were fixed.',
        ],
    },
    {
        name: 'Franz Ian M. Villa',
        role: 'Programmer & Software Developer',
        photo: '/images/team/franz-villa.jpg',
        contributions: [
            'Built the admin and staff dashboards, including the billed-vs-collected and consumption charts.',
            'Moved the list queries and search cleaning into services, as required.',
            'Fixed the phone layout so every page fits the screen, and added the sliding table buttons.',
            'Wrote and maintained the automated tests, and fixed the build and test errors.',
            'Reviewed and corrected the project documentation.',
        ],
    },
];

export default function Welcome() {
    const { auth, page } = usePage<WelcomePage>().props;
    const [menuOpen, setMenuOpen] = useState(false);
    const navLinks = [
        { label: 'Home', href: route('home'), page: 'home' },
        { label: 'About', href: route('about'), page: 'about' },
    ];

    return (
        <>
            <Head title="Welcome">
                <link rel="preconnect" href="https://fonts.bunny.net" />
                <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />
            </Head>

            <div className="flex min-h-screen flex-col bg-white text-[#07103a]">
                {/* Header */}
                <header className="sticky top-0 z-20 border-b border-slate-200 bg-white">
                    <div className="mx-auto flex h-20 max-w-[1536px] items-center justify-between gap-4 px-5 sm:px-8 lg:h-24 lg:px-12">
                        <a href={route('home')} onClick={() => setMenuOpen(false)} className="flex items-center gap-3">
                            <Zap className="size-10 fill-amber-400 text-amber-400 lg:size-12" aria-hidden="true" />
                            <span className="flex flex-col">
                                <span className="text-2xl leading-tight font-bold text-[#0038b8] lg:text-3xl">E-Billing</span>
                                <span className="text-xs text-[#07103a] sm:text-sm">Electrical Billing System</span>
                            </span>
                        </a>

                        <nav className="hidden h-full items-stretch gap-3 lg:flex" aria-label="Main">
                            {navLinks.map((link) => (
                                <a
                                    key={link.href}
                                    href={link.href}
                                    onClick={() => setMenuOpen(false)}
                                    className={`flex items-center border-b-[3px] px-3 font-medium transition-colors hover:text-[#0038b8] xl:px-5 ${
                                        page === link.page ? 'border-[#0038b8] text-[#0038b8]' : 'border-transparent text-slate-700'
                                    }`}
                                >
                                    {link.label}
                                </a>
                            ))}
                        </nav>

                        <div className="flex items-center gap-3 sm:gap-8">
                            {!auth.user && (
                                <Link href={route('login')} className="hidden font-semibold text-[#0038b8] hover:underline sm:inline">
                                    Login
                                </Link>
                            )}
                            {auth.user && (
                                <Link
                                    href={route('dashboard')}
                                    className="rounded-md bg-[#0038b8] px-4 py-2.5 text-sm font-semibold whitespace-nowrap text-white transition-colors hover:bg-[#002c91] sm:px-6 sm:py-3 sm:text-base"
                                >
                                    Dashboard
                                </Link>
                            )}
                            <button
                                type="button"
                                onClick={() => setMenuOpen((open) => !open)}
                                className="rounded-md p-1 text-slate-700 lg:hidden"
                                aria-label="Toggle menu"
                                aria-expanded={menuOpen}
                            >
                                {menuOpen ? <X className="size-6" /> : <Menu className="size-6" />}
                            </button>
                        </div>
                    </div>

                    {menuOpen && (
                        <nav className="flex flex-col border-t border-slate-200 px-5 py-2 lg:hidden" aria-label="Mobile">
                            {navLinks.map((link) => (
                                <a
                                    key={link.href}
                                    href={link.href}
                                    onClick={() => setMenuOpen(false)}
                                    className={`py-2.5 font-medium ${page === link.page ? 'text-[#0038b8]' : 'text-slate-700'}`}
                                >
                                    {link.label}
                                </a>
                            ))}
                            {!auth.user && (
                                <Link href={route('login')} className="py-2.5 font-semibold text-[#0038b8] sm:hidden">
                                    Login
                                </Link>
                            )}
                        </nav>
                    )}
                </header>

                <main className="flex-1">
                    {page === 'home' ? (
                        <>
                            {/* Hero */}
                            <section id="home" className="relative scroll-mt-24 overflow-hidden bg-[#f3f6fc] px-5 pt-10 pb-12 text-center">
                                {/* Decorative curved lines */}
                                <svg
                                    className="pointer-events-none absolute inset-0 h-full w-full text-[#0038b8]/[0.07]"
                                    viewBox="0 0 1536 490"
                                    preserveAspectRatio="none"
                                    fill="none"
                                    aria-hidden="true"
                                >
                                    {Array.from({ length: 10 }, (_, i) => (
                                        <g key={i} stroke="currentColor">
                                            <path d={`M0 ${110 + i * 16} C 180 ${230 + i * 14}, 330 ${370 + i * 12}, 560 ${490 + i * 8}`} />
                                            <path d={`M1000 ${490 + i * 8} C 1180 ${400 + i * 10}, 1330 ${170 + i * 18}, 1536 ${100 + i * 20}`} />
                                        </g>
                                    ))}
                                </svg>

                                <div className="relative mx-auto max-w-5xl">
                                    <p className="inline-flex items-center gap-2 rounded-full bg-amber-100/70 px-6 py-2 text-xs font-semibold tracking-wide text-orange-600 uppercase sm:text-base">
                                        <Zap className="size-4 shrink-0 fill-amber-400 text-amber-400" aria-hidden="true" />
                                        Smarter Electricity Management
                                    </p>

                                    <h1 className="mt-5 text-4xl leading-[1.12] font-bold tracking-tight sm:text-5xl lg:text-[4rem]">
                                        Manage Your Electricity Bills <span className="block text-[#0038b8]">With Ease.</span>
                                    </h1>

                                    <p className="mx-auto mt-4 max-w-xl text-base leading-7 text-slate-600 sm:text-lg">
                                        A simple and reliable system for managing electricity customers, meter readings, bill generation, and payments
                                        — all in one place. Built for Philippine households and organizations.
                                    </p>

                                    <div className="mt-6 flex flex-col items-center justify-center gap-4 sm:flex-row sm:gap-5">
                                        <a
                                            href={route('about')}
                                            onClick={() => setMenuOpen(false)}
                                            className="inline-flex w-full max-w-64 items-center justify-center gap-2.5 rounded-md border border-[#0038b8] bg-[#0038b8] px-8 py-3 font-semibold text-white transition-colors hover:bg-[#002c91] sm:w-auto"
                                        >
                                            <Rocket className="size-5" aria-hidden="true" />
                                            Explore Features
                                        </a>
                                        <a
                                            href={route('about')}
                                            onClick={() => setMenuOpen(false)}
                                            className="inline-flex w-full max-w-64 items-center justify-center rounded-md border border-[#0038b8] bg-white px-8 py-3 font-semibold text-[#0038b8] transition-colors hover:bg-blue-50 sm:w-48"
                                        >
                                            Learn More
                                        </a>
                                    </div>

                                    <p className="mt-6 flex items-center justify-center gap-3 text-base text-slate-600 sm:text-lg">
                                        <ShieldCheck className="size-6" aria-hidden="true" />
                                        Organized. Reliable. Efficient.
                                    </p>
                                </div>
                            </section>
                        </>
                    ) : (
                        <>
                            <section className="bg-[#f3f6fc] px-5 py-16 text-center sm:py-24">
                                <div className="mx-auto max-w-3xl">
                                    <p className="inline-flex items-center gap-2 rounded-full bg-amber-100/70 px-5 py-2 text-sm font-semibold tracking-wide text-orange-600 uppercase">
                                        <Zap className="size-4 fill-amber-400 text-amber-400" aria-hidden="true" />
                                        About the system
                                    </p>
                                    <h1 className="mt-5 text-4xl font-bold tracking-tight sm:text-5xl">About E-Billing</h1>
                                    <p className="mt-5 text-base leading-7 text-slate-600 sm:text-lg">
                                        A simple and reliable system for managing electricity customers, meter readings, bill generation, and payments
                                        — all in one place. Built for Philippine households and organizations.
                                    </p>
                                </div>
                            </section>

                            <section className="px-5 py-12 sm:px-8 lg:px-[61px]">
                                <div className="mx-auto max-w-[1414px]">
                                    <div className="text-center">
                                        <h2 className="text-2xl font-bold sm:text-3xl">Manage billing in one place</h2>
                                        <p className="mt-2 text-slate-600">
                                            E-Billing brings everyday electricity billing tasks together, from customer records through payment
                                            tracking.
                                        </p>
                                    </div>
                                    <ul className="mt-7 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                                        {features.map(({ icon: Icon, title, description }) => (
                                            <li key={title} className="flex gap-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                                                <span className="flex size-[72px] shrink-0 items-center justify-center rounded-lg bg-[#edf3ff]">
                                                    <Icon className="size-9 text-[#0038b8]" strokeWidth={2.25} aria-hidden="true" />
                                                </span>
                                                <div>
                                                    <h3 className="font-semibold">{title}</h3>
                                                    <p className="mt-2 text-sm leading-6 text-slate-600">{description}</p>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </section>

                            <section className="bg-[#f3f6fc] px-5 py-14 sm:px-8 lg:px-[61px]">
                                <div className="mx-auto max-w-5xl">
                                    <div className="text-center">
                                        <h2 className="text-2xl font-bold sm:text-3xl">Meet the team</h2>
                                        <p className="mx-auto mt-2 max-w-2xl text-slate-600">
                                            E-Billing was built by two BSCS 3A students of Colegio de Sta. Ana de Victorias for the Software Engineering
                                            course.
                                        </p>
                                    </div>
                                    <ul className="mt-8 grid grid-cols-1 gap-6 md:grid-cols-2">
                                        {team.map((member) => (
                                            <li
                                                key={member.name}
                                                className="flex flex-col items-center rounded-lg border border-slate-200 bg-white p-6 text-center shadow-sm sm:p-8"
                                            >
                                                <img
                                                    src={member.photo}
                                                    alt={`Photo of ${member.name}`}
                                                    width={176}
                                                    height={176}
                                                    loading="lazy"
                                                    className="size-40 rounded-full object-cover ring-4 ring-[#edf3ff] sm:size-44"
                                                />
                                                <h3 className="mt-5 text-xl font-bold">{member.name}</h3>
                                                <p className="mt-1 font-semibold text-[#0038b8]">{member.role}</p>
                                                <p className="mt-5 self-start text-sm font-semibold tracking-wide text-slate-500 uppercase">
                                                    Contributions
                                                </p>
                                                <ul className="mt-3 space-y-2.5 text-left">
                                                    {member.contributions.map((point) => (
                                                        <li key={point} className="flex gap-3 text-sm leading-6 text-slate-600">
                                                            <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-[#0038b8]" aria-hidden="true" />
                                                            <span>{point}</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </section>
                        </>
                    )}
                </main>

                {/* Footer */}
                <footer className="px-5 py-7 text-center text-slate-600">© {new Date().getFullYear()} E-Billing System. All rights reserved.</footer>
            </div>
        </>
    );
}
