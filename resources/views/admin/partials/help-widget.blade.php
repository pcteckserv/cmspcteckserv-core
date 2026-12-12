{{-- Preservar a posição mesmo com CSS compilado de versões anteriores. --}}
<style>
    .cms-help-widget.cms-help-widget { position: relative; inset: auto; z-index: auto; }
    .cms-help-widget [data-cms-help-toggle] { position: static; inset: auto; border-radius: .375rem; width: auto; height: auto; min-height: 2rem; box-shadow: none; }
    .cms-help-widget [data-cms-help-panel] { position: absolute; top: calc(100% + .5rem); bottom: auto; right: 0; max-width: calc(100vw - 2rem); max-height: calc(100dvh - 8rem); overflow-y: auto; }
    @media (max-width: 767.98px) { .cms-help-widget [data-cms-help-panel] { position: fixed; top: var(--cms-help-top, 5rem); right: 1rem; max-height: calc(100dvh - 6rem); } }
</style>
<div class="cms-help-widget" data-cms-help-widget>
    <button class="cms-help-button btn btn-outline-primary btn-sm d-inline-flex align-items-center justify-content-center" type="button" data-cms-help-toggle aria-expanded="false" aria-controls="cms-help-panel" aria-label="Ajuda e contactos" title="Ajuda e contactos">
        <svg aria-hidden="true" width="20" height="20" fill="none" viewBox="0 0 24 24"><path d="M4 13v-2a8 8 0 0 1 16 0v2M4 12H3v6h4v-6H4Zm16 0h1v6h-4v-6h3Zm0 6v1a2 2 0 0 1-2 2h-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
    <div class="cms-help-panel shadow-lg" id="cms-help-panel" data-cms-help-panel role="region" aria-labelledby="cms-help-heading" hidden>
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
            <div>
                <div class="text-secondary small">Assistência</div>
                <h2 class="h5 mb-0" id="cms-help-heading">Contactos PCTECKSERV</h2>
            </div>
            <button class="btn-close" type="button" data-cms-help-close aria-label="Fechar ajuda"></button>
        </div>

        <div class="vstack gap-3">
            <section>
                <div class="fw-semibold mb-1">Email</div>
                <div><span class="text-secondary">Geral:</span> <a href="mailto:geral@pcteckserv.com">geral@pcteckserv.com</a></div>
                <div><span class="text-secondary">Comercial:</span> <a href="mailto:comercial@pcteckserv.com">comercial@pcteckserv.com</a></div>
            </section>

            <section>
                <div class="fw-semibold mb-1">WhatsApp</div>
                <div><a href="https://wa.me/351924015505" target="_blank" rel="noopener">+351 924 015 505</a></div>
                <div><a href="https://wa.me/351258248813" target="_blank" rel="noopener">+351 258 248 813</a></div>
            </section>

            <section>
                <div class="fw-semibold mb-1">Telefone</div>
                <div><a href="tel:+351258012809">+351 258 012 809</a></div>
            </section>
        </div>
    </div>

</div>
