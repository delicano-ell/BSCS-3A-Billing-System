import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center rounded-md">
                <AppLogoIcon className="size-5 fill-current text-white dark:text-black" />
            </div>
            <div className="ml-1 grid min-w-0 flex-1 text-left text-sm">
                <span className="mb-0.5 line-clamp-2 whitespace-normal break-words leading-tight font-semibold group-data-[collapsible=icon]:hidden">
                    Electrical Billing System
                </span>
            </div>
        </>
    );
}
