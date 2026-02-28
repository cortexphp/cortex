import AppLogoIcon from "./app-logo-icon";

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground">
                <AppLogoIcon className="size-7 fill-current text-white" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-lg">
                <span className="mb-0.5 truncate leading-tight">
                    <span className="font-semibold">Cortex</span> Studio
                </span>
            </div>
        </>
    );
}
