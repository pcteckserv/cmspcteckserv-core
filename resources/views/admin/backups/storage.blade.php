<section class="bg-white border rounded-2 p-4 mb-4" aria-labelledby="backup-storage-heading">
    <div class="d-flex flex-wrap justify-content-between gap-3">
        <div><h2 class="h5" id="backup-storage-heading">Espaço dos backups no destino</h2><p class="small text-secondary">{{ $destination->name }} · {{ $destination->storage_limit_bytes === null ? 'Sem limite configurado' : 'Limite: '.number_format($destination->storage_limit_bytes / 1000000000, 3, ',', ' ').' GB' }}</p></div>
        @can('backups.configure')
            <form method="POST" action="{{ route('admin.backups.destinations.storage', $destination) }}">@csrf<button class="btn btn-outline-secondary">Atualizar ocupação</button></form>
        @endcan
    </div>
    @if($destination->storage_checked_at && $destination->storage_used_bytes !== null)
        @php($storagePercent = $destination->storage_limit_bytes ? min(100, 100 * $destination->storage_used_bytes / $destination->storage_limit_bytes) : 0)
        <p class="mb-2">{{ number_format($destination->storage_used_bytes / 1000000000, 3, ',', ' ') }} GB utilizados @if($destination->storage_limit_bytes) · {{ number_format($storagePercent, 3, ',', ' ') }}% @endif</p>
        @if($destination->storage_limit_bytes)
            <div class="progress" role="progressbar" aria-label="Ocupação do destino" aria-valuenow="{{ $storagePercent }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar {{ $storagePercent >= 100 ? 'bg-danger' : '' }}" style="width: {{ $storagePercent }}%"></div></div>
            <p class="small text-secondary mt-2">{{ number_format(max(0, $destination->storage_limit_bytes - $destination->storage_used_bytes) / 1000000000, 3, ',', ' ') }} GB disponíveis dentro do limite.</p>
        @endif
        <p class="small text-secondary">Verificado em {{ $destination->storage_checked_at->format('d/m/Y H:i') }}.</p>
    @else
        <p class="text-secondary">Ocupação ainda não verificada.</p>
    @endif
    @can('backups.configure')
        <details><summary>Alterar limite de espaço</summary>
            <form class="mt-3" method="POST" action="{{ route('admin.backups.destinations.storage', $destination) }}">@csrf
                <label class="form-label" for="storage_limit_gb">Limite máximo em GB</label>
                <div class="d-flex flex-wrap gap-2"><input class="form-control w-auto" id="storage_limit_gb" name="storage_limit_gb" inputmode="decimal" value="{{ old('storage_limit_gb', $destination->storage_limit_bytes === null ? '' : number_format($destination->storage_limit_bytes / 1000000000, 3, ',', '')) }}"><button class="btn btn-primary">Guardar limite</button></div>
                <p class="form-text">1 GB = 1 000 000 000 bytes. Vazio remove o limite. Conta os ficheiros na pasta configurada, incluindo subpastas. Não mede o espaço livre total do alojamento. Com limite, o backup é bloqueado se não houver espaço ou se a ocupação não puder ser verificada.</p>
            </form>
        </details>
    @endcan
</section>
