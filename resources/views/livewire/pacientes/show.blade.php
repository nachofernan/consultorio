<div>
    @php
        $estadoBadge = [
            'activo' => 'bg-green-50 text-green-700 ring-green-600/20',
            'pausado' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'en_alta' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
            'inactivo' => 'bg-gray-100 text-gray-500 ring-gray-500/20',
        ];
        $estadoLabel = [
            'activo' => 'Activo',
            'pausado' => 'Pausado',
            'en_alta' => 'En alta',
            'inactivo' => 'Inactivo',
        ];
        $tipoLabel = [
            'obra_social' => 'Obra social',
            'prepaga' => 'Prepaga',
            'ipross' => 'IPROSS',
            'otro' => 'Otro',
        ];
        // Los estados de la SESION son otro eje que los del paciente de arriba (D-020):
        // contestan "¿pasó y cobra?", no en qué momento del tratamiento está la persona.
        $estadoSesionLabel = [
            'programada' => 'Programada',
            'realizada' => 'Realizada',
            'cancelada' => 'Cancelada',
            'ausente' => 'Ausente',
        ];
        $estadoSesionBadge = [
            'programada' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
            'realizada' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'cancelada' => 'bg-gray-100 text-gray-400 ring-gray-500/20',
            'ausente' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        ];
        $inputBase = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500';
        $labelBase = 'mb-1 block text-xs font-medium text-gray-600';
    @endphp

    <div class="mb-6 flex items-center gap-3">
        <a href="{{ route('pacientes.index') }}" class="text-sm text-gray-500 hover:text-gray-900" wire:navigate>← Volver al listado</a>
    </div>

    @include('livewire.pacientes.show.header')

    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('ok') }}</div>
    @endif

    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    @include('livewire.pacientes.show.kpis')
    @include('livewire.pacientes.show.sesiones')
    @include('livewire.pacientes.show.presentaciones')
    @include('livewire.pacientes.show.facturas')

    @include('livewire.pacientes.show.modal-sesion')
    @include('livewire.pacientes.show.modal-cobro')
    @include('livewire.pacientes.show.modal-nuevo-cobro')
    @include('livewire.pacientes.show.modal-editar-cobro')
    @include('livewire.pacientes.show.modal-presentacion')
    @include('livewire.pacientes.show.modal-editar-presentacion')
    @include('livewire.pacientes.show.modal-facturar-presentacion')
    @include('livewire.pacientes.show.modal-factura')
    @include('livewire.pacientes.show.modal-ver-factura')
    @include('livewire.pacientes.show.modal-editar-factura')
    @include('livewire.pacientes.show.modal-editar-factura-presentacion')
</div>
