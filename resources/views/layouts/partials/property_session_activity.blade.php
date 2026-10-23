<span
    class="property-collapse-text relative z-10 flex flex-col gap-0.5 text-[11px]"
    title="Time since you signed in"
    x-data="{
        since: @js($activeSince), elapsed: '', timer: null,
        refreshElapsed() {
            const minutes = Math.max(0, Math.floor((Date.now() / 1000 - this.since) / 60));
            const days = Math.floor(minutes / 1440);
            const hours = Math.floor((minutes % 1440) / 60);
            const remainder = minutes % 60;
            this.elapsed = days ? `${days}d ${hours}h ${remainder}m` : (hours ? `${hours}h ${remainder}m` : `${remainder}m`);
        },
        init() { this.refreshElapsed(); this.timer = setInterval(() => this.refreshElapsed(), 60000); },
        destroy() { if (this.timer) clearInterval(this.timer); }
    }"
>
    <span class="inline-flex items-center gap-1.5 font-semibold text-emerald-200"><span class="h-1.5 w-1.5 rounded-full bg-emerald-300 shadow-[0_0_8px_rgba(110,231,183,.9)]"></span>Active</span>
    <span class="text-white/85">Active for <span x-text="elapsed"></span></span>
</span>
