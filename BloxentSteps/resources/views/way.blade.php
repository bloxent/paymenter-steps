@once('bxt-way')
<style>
.bxt-bars { display: flex; gap: .3rem; width: 100%; } .bxt-bars i { flex: 1; height: .4rem; border-radius: 1rem; background: color-mix(in srgb, var(--color-base) 16%, transparent); transition: background .3s ease-out; } .bxt-bars i.is-done { background: var(--color-primary); } .bxt-bars i.is-now { background: color-mix(in srgb, var(--color-primary) 50%, transparent); }
.bxt-way > li { position: relative; padding-inline-start: 1.6rem; padding-block-end: 1.35rem; } .bxt-way > li:last-child { padding-block-end: 0; }
.bxt-way > li::before { content: ''; position: absolute; inset-inline-start: 0; top: .42rem; width: .7rem; height: .7rem; border-radius: 50%; background: color-mix(in srgb, var(--color-base) 28%, var(--bx-fill)); } .bxt-way > li:is(.is-done, .is-now)::before { background: var(--color-primary); }
.bxt-way > li:not(:last-child)::after { content: ''; position: absolute; inset-inline-start: .29rem; top: 1.45rem; bottom: -.1rem; width: .12rem; border-radius: 1rem; background: color-mix(in srgb, var(--color-base) 16%, transparent); } .bxt-way > li.is-done::after { background: var(--color-primary); }
.bxt-way .is-later strong { font-weight: 500; color: var(--color-muted); }
.bxt-kept { display: flex; flex-wrap: wrap; gap: .4rem 1rem; }
</style>
@endonce
