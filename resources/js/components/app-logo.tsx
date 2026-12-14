export default function AppLogo() {
    return (
        <>
            <img
                src="/logo-loteria.png"
                alt="Lotería Chaqueña"
                className="h-9 w-auto max-w-24 shrink-0 object-contain group-data-[collapsible=icon]:h-8 group-data-[collapsible=icon]:max-w-8 dark:[filter:drop-shadow(0_0_1px_rgb(255_255_255/0.9))_drop-shadow(0_0_1px_rgb(255_255_255/0.6))]"
            />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    Sorteador
                </span>
            </div>
        </>
    );
}
