{{--
  Created on   : Tue Jun 02 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : entry-type-protocols.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

@extends('layouts.app')
@section('title', __('Drilldown: Defektprotokolle (Auftragstyp)'))
@section('nav-title', __('Drilldown: Defektprotokolle (Auftragstyp)'))

@section('content')
<x-page-shell>
    <x-slot:toolbar>
        <x-page-toolbar :back="$backUrl" :back-label="__('Zur Auftragstypanalyse')">
            <x-slot:subtitle>
                {{ __('Auftragstyp') }}: {{ $entryTypeLabel }} · {{ $label }}
            </x-slot:subtitle>
            <x-slot:actions>
                @include('reports.drilldown._export_actions', ['route' => 'reports.entry-types.drilldown.protocols', 'params' => $drilldownParams])
            </x-slot:actions>
        </x-page-toolbar>
    </x-slot:toolbar>

    @include('reports.drilldown._protocols_table')
</x-page-shell>
@endsection
