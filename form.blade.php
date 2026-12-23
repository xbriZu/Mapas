@extends(isset($isModal) && $isModal ? 'lista_mensajes.modal_layout' : 'adminlte::page')
@section('title', $modo === 'crear' ? 'Crear evento' : 'Actualizar lista de mensajes')
@section('content_header')
@stop
@section('content')
@if(!isset($isModal) || !$isModal)
    <div class="animated-bg"></div>
    <div class="floating-particles" id="particles"></div>
    {{-- Sidebar hint --}}
    <div class="sidebar-hint" id="sidebarHint">
        <div class="hint-pill"><i class="fas fa-chevron-right"></i></div>
        <span class="hint-tooltip">Menú</span>
    </div>
    <div class="sidebar-trigger" id="sidebarTrigger"></div>
@endif
<div class="wo-create-container {{ $modo === 'crear' ? 'modo-crear' : 'modo-editar' }}" {!! (isset($isModal) && $isModal) ? 'style="padding: 1.5rem 2rem; max-width: 100%; border-radius: 0; box-shadow: none;"' : '' !!}>
    {{-- Header --}}
    <div class="create-header" {!! (isset($isModal) && $isModal) ? 'style="margin-bottom: 1.5rem; border-radius: 16px; box-shadow: var(--glass-shadow);"' : '' !!}>
        <div class="header-left" style="display: flex; justify-content: flex-start;">
            @if(!isset($isModal) || !$isModal)
                <a href="{{ $returnToUrl ?? (($grupo ?? 'gdi') === 'mit' ? route('mit.lista-mensajes.index') : route('lista-mensajes.index')) }}"
                    class="back-link">
                    <i class="fas fa-arrow-left"></i>
                </a>
            @endif
        </div>
        <div class="header-center"
            style="position: relative; display: flex; align-items: center; justify-content: center;">
            <div style="position: absolute; right: calc(100% + 1rem); top: 50%; transform: translateY(-50%);">
                <div class="hero-icon">
                    @if(isset($action) && $action === 'close')
                        <i class="fas fa-power-off" style="font-size:1.6rem;color:#ff3d71"></i>
                    @elseif(isset($action) && $action === 'update')
                        <i class="fas fa-sync-alt" style="font-size:1.6rem;color:#ff7300"></i>
                    @else
                        <i class="fas fa-broadcast-tower" style="font-size:1.6rem;color:var(--accent-violet)"></i>
                    @endif
                </div>
            </div>
            <div class="header-title-block">
                @if(isset($action) && $action === 'close')
                    <h1>Cerrar evento</h1>
                @elseif(isset($action) && $action === 'update')
                    <h1>Actualizar evento</h1>
                @else
                    <h1>{{ $modo === 'crear' ? (($grupo ?? 'gdi') === 'mit' ? 'Nueva lista de mensaje' : 'Nueva lista de mensaje') : 'Actualizar / Cerrar' }}
                    </h1>
                @endif
                @if($modo === 'editar' && isset($creatorName))
                    <div
                        style="display: flex; gap: 1rem; align-items: center; justify-content: center; margin-top: 0.5rem; font-size: 0.85rem; color: var(--text-muted);">
                        <span><i class="fas fa-user-plus" style="color: var(--primary);"></i> Creado por: <strong
                                style="color: #fff;">{{ $creatorName }}</strong></span>
                        @if(isset($updaterName) && $updaterName !== '—' && $updaterName !== $creatorName)
                            <span style="opacity: 0.5;">|</span>
                            <span><i class="fas fa-user-edit" style="color: var(--warning);"></i> Ultima modificación: <strong
                                    style="color: #fff;">{{ $updaterName }}</strong></span>
                        @endif
                    </div>
                @else
                    <span class="header-subtitle">Rellene los campos necesario para generar una nueva difusión</span>
                @endif
            </div>
        </div>
        <div class="header-right" style="display: flex; align-items: center; justify-content: flex-end; gap: 1rem;">
            @if($mensaje && $mensaje->event_id)
                <div class="inc-badge" {!! (isset($isModal) && $isModal) ? 'style="position: relative; z-index: 10; margin-right: 3.5rem;"' : 'style="position: relative; z-index: 10;"' !!}>
                    <i class="fas fa-link"></i>
                    Evento #{{ $mensaje->event_id }}
                </div>
            @endif
        </div>
    </div>
    {{-- Alerts --}}
    @if(session('error'))
        <div class="alert-box alert-error">
            <i class="fas fa-exclamation-circle"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    {{-- Form --}}
    <form id="formListaMensaje" method="POST" action="{{ route('lista-mensajes.enviar') }}">
        @csrf
        @if(!empty($returnWo))
            <input type="hidden" name="return_wo" value="{{ $returnWo }}">
        @endif
        <input type="hidden" name="event_id" value="{{ $mensaje?->event_id ?? -1 }}">
        @if(!empty($mensaje?->swap_item_id))
            <input type="hidden" name="swap_item_id" value="{{ $mensaje->swap_item_id }}">
        @endif
        @if(!empty($mensaje?->prioritized_site_item_id))
            <input type="hidden" name="prioritized_site_item_id" value="{{ $mensaje->prioritized_site_item_id }}">
        @endif
        <input type="hidden" name="incidenceCheck" value="83">
        <input type="hidden" name="place" id="placeHidden" value="{{ old('place', $mensaje?->place ?? '') }}">
        {{-- Campos ocultos con valores predeterminados o heredados --}}
        <input type="hidden" name="category" value="{{ old('category', $mensaje?->category ?? 7) }}">
        <input type="hidden" name="priority" value="{{ old('priority', $mensaje?->priority ?? 59) }}">
        <input type="hidden" name="message_scope" value="{{ old('message_scope', $mensaje?->message_scope ?? 94) }}">
        @if($modo === 'crear')
            <input type="hidden" name="message_status" value="30">
        @endif
        {{-- Sección 1: Configuración --}}
        <section class="form-section" @if($modo !== 'crear') style="display:none" @endif>
            <div class="section-header">
                <div class="section-icon"><i class="fas fa-cog"></i></div>
                <div class="section-title">
                    <h2>Clasificación</h2>
                    <span>Tipo de evento y falla presentada</span>
                </div>
                <span class="section-badge required-badge">REQUERIDO</span>
            </div>
            <div class="section-content">
                {{-- Preset de evento: LO PRIMERO --}}
                @php
                    $currentPresetKey = old('preset_key', $mensaje?->preset_key ?? ($mensaje?->swap_item_id ? 'swap' : ($mensaje?->prioritized_site_item_id ? 'prioritized_sites' : '')));
                @endphp
                <div class="field-group" @if($modo === 'editar') style="display:none" @endif>
                    <label class="field-label required"><i class="fas fa-magic"></i> Preset del evento</label>
                    <select class="field-select native-picker-select" id="eventPresetType" name="preset_key"
                        aria-hidden="true" tabindex="-1">
                        <option value="">— Elegir preset —</option>
                        <optgroup label="Telefonía móvil">
                            <option value="rbs" @selected($currentPresetKey === 'rbs')>Caída de RBs / Servicio móvil
                            </option>
                        </optgroup>
                        @if(($grupo ?? 'gdi') === 'mit')
                            <optgroup label="Roaming">
                                <option value="roaming" @selected($currentPresetKey === 'roaming')>Problemas con servicios de
                                    Roaming internacional</option>
                            </optgroup>
                        @endif
                        @if(($grupo ?? 'gdi') !== 'mit')
                            <optgroup label="Telefonía fija">
                                <option value="telefonia_fija" @selected($currentPresetKey === 'telefonia_fija')>VoIP</option>
                            </optgroup>
                            <optgroup label="Servicio TV">
                                <option value="tv_acceso" @selected($currentPresetKey === 'tv_acceso')>Acceso</option>
                                <option value="tv_audio" @selected($currentPresetKey === 'tv_audio')>Audio</option>
                                <option value="tv_audio_video" @selected($currentPresetKey === 'tv_audio_video')>Audio y video
                                </option>
                                <option value="tv_entorno" @selected($currentPresetKey === 'tv_entorno')>Entorno del usuario
                                </option>
                                <option value="tv_grilla" @selected($currentPresetKey === 'tv_grilla')>Grilla</option>
                                <option value="tv_happiness_score" @selected($currentPresetKey === 'tv_happiness_score')>
                                    Happiness score</option>
                                <option value="tv_imagen" @selected($currentPresetKey === 'tv_imagen')>Imagen</option>
                                <option value="tv_provision" @selected($currentPresetKey === 'tv_provision')>Provisionamiento
                                    de servicio</option>
                                <option value="tv_reproduccion" @selected($currentPresetKey === 'tv_reproduccion')>
                                    Reproducción</option>
                                <option value="tv_stb" @selected($currentPresetKey === 'tv_stb')>Set Top Box</option>
                                <option value="tv_conexion_segura" @selected($currentPresetKey === 'tv_conexion_segura')>
                                    Conexión segura</option>
                                <option value="tv_plataformas" @selected($currentPresetKey === 'tv_plataformas')>Plataformas
                                    (Externas / OTT)</option>
                            </optgroup>
                            <optgroup label="Movistar en casa">
                                <option value="gpon" @selected($currentPresetKey === 'gpon')>Internet GPON</option>
                            </optgroup>
                            <optgroup label="AUTOMÁTICAS">
                                <option value="swap" @selected($currentPresetKey === 'swap')>Swap</option>
                                @if($modo === 'editar' && $currentPresetKey === 'prioritized_sites')
                                    <option value="prioritized_sites" selected hidden>Sitios priorizados</option>
                                @endif
                            </optgroup>
                        @endif
                        <optgroup label="Plantilla libre">
                            <option value="libre" @selected($currentPresetKey === 'libre')>Completar evento manualmente
                            </option>
                        </optgroup>
                    </select>
                    <div class="preset-picker" id="eventPresetPicker" data-picker-direction="down"></div>
                </div>
                {{-- Grupo funcional oculto, se setea por JS según preset (o hereda si estamos editando) --}}
                @if(!empty($nocIncidentOptions ?? []))
                    <div class="field-group" id="nocIncidentGroup" style="display:none;margin-top:.75rem">
                        <label class="field-label">
                            <i class="fas fa-wave-square"></i> Incidencia NOC / Remedy (opcional)
                            <span id="mirStatusIcon"
                                style="display:none; margin-left:.5rem; font-size:1.15em; vertical-align: middle;"></span>
                        </label>
                        <select class="field-select native-picker-select" id="nocIncidentPreset" aria-hidden="true"
                            tabindex="-1">
                            <option value="">— No precargar con incidencia —</option>
                            @foreach(($nocIncidentOptions ?? []) as $nocIncidentOption)
                                <option value="{{ $nocIncidentOption['id'] }}">
                                    {{ $nocIncidentOption['label'] }}{{ ($nocIncidentOption['source'] ?? '') === 'tv' ? ' - TV' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="preset-picker" id="nocIncidentPicker"></div>
                        <div class="field-hint" id="nocIncidentHintMir" style="display:none">
                            <strong>MIR:</strong> se completan región, provincia, localidades, WO si corresponde y fecha de
                            inicio del evento. Si todavía no hay WO, queda asociado el INC.
                        </div>
                        <div class="field-hint" id="nocIncidentHintTv" style="display:none">
                            <strong>TV:</strong> se precarga <strong>País</strong> como región/ubicación, fecha de evento y
                            WO si corresponde; si todavía no hay WO, queda asociado al UDO.
                        </div>
                    </div>
                @endif
                {{-- Sub-selector de falla específica --}}
                <div class="field-group" id="presetFallaGroup" style="display:none;margin-top:.75rem">
                    <label class="field-label required"><i class="fas fa-list-ul"></i> Falla específica</label>
                    <select class="field-select native-picker-select" id="presetFallaSelect" aria-hidden="true"
                        tabindex="-1">
                        <option value="">— Elegir falla —</option>
                    </select>
                    <div class="preset-picker" id="presetFallaPicker"></div>
                    <div class="preset-falla-multi" id="presetFallaMulti" style="display:none"></div>
                    <div class="field-hint" id="presetFallaMultiHint" style="display:none">
                        Podés seleccionar más de una plataforma que tenga problemas. Se acumularán automáticamente en el
                        mensaje.
                    </div>
                </div>
                {{-- Sitios afectados (falla Problemas de performance de Red) --}}
                <div class="field-group" id="performanceSitesGroup" style="display:none;margin-top:.75rem">
                    <div
                        style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.35rem;">
                        <label class="field-label"
                            style="margin-bottom:0; display: flex; align-items: center; gap: 0.45rem;">
                            <i class="fas fa-broadcast-tower" style="color: var(--accent-violet, #a855f7);"></i> Sitios
                            afectados (Performance)
                            <span id="performanceSitesCountBadge" class="badge"
                                style="display:none; background: rgba(168, 85, 247, 0.25); color: #e9d5ff; font-size: 0.72rem; padding: 0.2em 0.55em; border-radius: 9999px;">0</span>
                        </label>
                        <span style="font-size: 0.72rem; color: var(--text-muted, #94a3b8);">Búsqueda de sitios (a dedo)
                            y enlaces a mapas</span>
                    </div>
                    <div class="site-search-wrapper" style="position: relative;">
                        <div style="display: flex; gap: 0.5rem;">
                            <div style="position: relative; flex: 1;">
                                <input type="text" class="field-input" id="performanceSiteInput"
                                    placeholder="Buscar sitio por código o nombre (ej: BA001 o PALERMO)..."
                                    autocomplete="off">
                                <i class="fas fa-search"
                                    style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted, #94a3b8); pointer-events: none;"></i>
                            </div>
                            <button type="button" class="btn btn-outline-primary" id="btnPerformanceAddSiteManual"
                                style="border-radius: 8px; font-size: 0.82rem; padding: 0.35rem 0.85rem; display: flex; align-items: center; gap: 0.35rem;"
                                title="Agregar sitio ingresado">
                                <i class="fas fa-plus"></i> Agregar
                            </button>
                        </div>
                        <div class="site-autocomplete-dropdown" id="performanceSiteDropdown" style="display: none;">
                        </div>
                    </div>
                    <div class="performance-sites-container" id="performanceSitesContainer"
                        style="display: flex; flex-direction: column; gap: 0.5rem; margin-top: 0.6rem;"></div>
                </div>
                <input type="hidden" name="functional_group" id="functionalGroupHidden"
                    value="{{ old('functional_group', $mensaje->functional_group ?? 13) }}">
                @if($modo !== 'crear')
                    <input type="hidden" name="message_status" value="{{ ($action ?? 'update') === 'close' ? 34 : 31 }}">
                @endif
            </div>
        </section>
        {{-- Importación automática Swap --}}
        <section class="form-section" id="sectionSwapUpload" style="display:none">
            <div class="section-header">
                <div class="section-icon"><i class="fas fa-file-excel"></i></div>
                <div class="section-title">
                    <h2>Importar campañas Swap</h2>
                    <span>El XLSX se agrupará por región y semana</span>
                </div>
                <span class="section-badge required-badge">XLSX</span>
            </div>
            <div class="section-content">
                <div class="swap-import-heading">
                    <div>
                        <span class="swap-import-eyebrow">Carga inteligente</span>
                        <h3>Prepará todas las campañas desde un solo archivo</h3>
                        <p>Validaremos el XLSX y armaremos una tarjeta independiente por región y semana antes de enviar
                            algo a LMSJ.</p>
                    </div>
                    <div class="swap-import-format"><i
                            class="fas fa-file-excel"></i><span>Excel</span><strong>.XLSX</strong></div>
                </div>

                <div class="swap-upload-zone" id="swapDropzone" role="button" tabindex="0"
                    aria-label="Seleccionar archivo XLSX para campañas Swap">
                    <input type="file" id="swapFileInput" name="swap_file" class="swap-file-native"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                    <div class="swap-upload-empty" data-swap-state="empty">
                        <span class="swap-upload-icon"><i class="fas fa-cloud-upload-alt"></i></span>
                        <div class="swap-upload-copy">
                            <strong>Arrastrá el XLSX hasta acá</strong>
                            <span>o <b>buscalo en tu equipo</b></span>
                            <small>Un archivo · máximo 10 MB</small>
                        </div>
                    </div>
                    <div class="swap-upload-selected" data-swap-state="selected" hidden>
                        <span class="swap-selected-icon"><i class="fas fa-file-excel"></i></span>
                        <div class="swap-selected-copy">
                            <strong id="swapFileName">archivo.xlsx</strong>
                            <span><b id="swapFileSize">0 KB</b> · Listo para procesar</span>
                        </div>
                        <button type="button" class="swap-file-remove" id="swapFileRemove" aria-label="Quitar archivo">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <div class="swap-file-error" id="swapFileError" role="alert" hidden></div>
                </div>

                <div class="swap-upload-requirements">
                    <div><i class="fas fa-columns"></i><span><strong>5 columnas</strong>Sitio, provincia, departamento,
                            localidad y semana</span></div>
                    <div><i class="fas fa-object-group"></i><span><strong>Agrupación automática</strong>Una campaña por
                            región y semana ISO</span></div>
                    <div><i class="fas fa-eye"></i><span><strong>Revisión previa</strong>Duplicados y omisiones visibles
                            antes de crear</span></div>
                </div>

                <div class="swap-import-note">
                    <i class="fas fa-shield-alt"></i>
                    <span><strong>Subir el archivo no impacta en LMSJ.</strong> Primero accederás a la vista del lote y
                        desde allí decidirás qué listas crear.</span>
                </div>
            </div>
        </section>
        {{-- Sección 2: Ubicación --}}
        <section class="form-section preset-dependent" id="sectionUbicacionRed"
            style="{{ $modo === 'editar' ? '' : 'display:none' }}">
            <div class="section-header">
                <div class="section-icon"><i class="fas fa-map-marked-alt"></i></div>
                <div class="section-title">
                    <h2>Ubicación</h2>
                    <span>Región y localidades afectadas</span>
                </div>
                <span class="section-badge required-badge">REQUERIDO</span>
            </div>
            <div class="section-content">
                <div class="subsection">
                    <span class="subsection-label"><i class="fas fa-globe-americas"
                            style="color:var(--accent-violet);margin-right:.35rem"></i> Regiones</span>
                    <div class="checkbox-grid regions-grid">
                        @php
                            $selectedRegions = old('region', $mensaje ? $mensaje->regions : []);
                            $availableRegions = array_filter(
                                \App\Models\ListaMensaje::REGIONS,
                                fn($label, $id) => (int) $id !== 46 && strtolower((string) $label) !== 'uruguay',
                                ARRAY_FILTER_USE_BOTH,
                            );
                        @endphp
                        @foreach($availableRegions as $id => $label)
                            <label class="checkbox-item {{ $id == 45 ? 'region-country-item' : '' }}">
                                <input type="checkbox" name="region[]" value="{{ $id }}" {{ in_array($id, (array) $selectedRegions) ? 'checked' : '' }}>
                                <span class="checkbox-box"><i class="fas fa-check"></i></span>
                                <span class="region-label-content">
                                    <span class="checkbox-text">{{ $label }}</span>
                                    @if(isset(\App\Models\ListaMensaje::REGION_HINTS[$id]))
                                        <span class="region-hint-icon"
                                            data-hint="{{ \App\Models\ListaMensaje::REGION_HINTS[$id] }}">
                                            <i class="fas fa-question-circle"></i>
                                            <span
                                                class="region-hint-tooltip">{{ \App\Models\ListaMensaje::REGION_HINTS[$id] }}</span>
                                        </span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
                {{-- Ubicación: Provincia + Localidades --}}
                <div class="subsection" id="subsectionUbicacion">
                    <div class="subsection-label-row">
                        <label class="field-label required" style="margin-bottom:0"><i class="fas fa-map-pin"></i>
                            Ubicación</label>
                        <button type="button" class="btn-add-location" id="btnAddLocation"
                            title="Agregar otra provincia">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                    <div id="locationRows">
                        <div class="location-row" data-index="0">
                            <div class="location-province-control">
                                <select class="field-select native-picker-select location-province" data-index="0"
                                    aria-hidden="true" tabindex="-1">
                                    <option value="">— Provincia —</option>
                                    <option value="BUENOS AIRES">Buenos Aires</option>
                                    <option value="CABA">CABA</option>
                                    <option value="CATAMARCA">Catamarca</option>
                                    <option value="CHACO">Chaco</option>
                                    <option value="CHUBUT">Chubut</option>
                                    <option value="CÓRDOBA">Córdoba</option>
                                    <option value="CORRIENTES">Corrientes</option>
                                    <option value="ENTRE RÍOS">Entre Ríos</option>
                                    <option value="FORMOSA">Formosa</option>
                                    <option value="JUJUY">Jujuy</option>
                                    <option value="LA PAMPA">La Pampa</option>
                                    <option value="LA RIOJA">La Rioja</option>
                                    <option value="MENDOZA">Mendoza</option>
                                    <option value="MISIONES">Misiones</option>
                                    <option value="NEUQUÉN">Neuquén</option>
                                    <option value="RÍO NEGRO">Río Negro</option>
                                    <option value="SALTA">Salta</option>
                                    <option value="SAN JUAN">San Juan</option>
                                    <option value="SAN LUIS">San Luis</option>
                                    <option value="SANTA CRUZ">Santa Cruz</option>
                                    <option value="SANTA FE">Santa Fe</option>
                                    <option value="SANTIAGO DEL ESTERO">Santiago del Estero</option>
                                    <option value="TIERRA DEL FUEGO">Tierra del Fuego</option>
                                    <option value="TUCUMÁN">Tucumán</option>
                                    <option value="PAÍS">País (Nacional)</option>
                                </select>
                                <div class="preset-picker location-province-picker"></div>
                            </div>
                            <div class="location-localities-wrap">
                                <input type="text" class="field-input location-localities" data-index="0"
                                    placeholder="Localidades separadas por coma">
                                <label class="lblTodaProvincia location-whole-province-toggle">
                                    <input type="checkbox" class="location-whole-province">
                                    <span class="checkbox-box"><i class="fas fa-check"></i></span>
                                    <span class="checkbox-text">Toda la provincia</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="location-preview" id="locationPreview"></div>
                </div>
            </div>
        </section>
        {{-- Sección 3: Detalle del evento --}}
        <section class="form-section preset-dependent" id="sectionDetalleEvento"
            style="{{ $modo === 'editar' ? '' : 'display:none' }}">
            <div class="section-header">
                <div class="section-icon"><i class="fas fa-clipboard-list"></i></div>
                <div class="section-title">
                    <h2>Detalles del evento</h2>
                    <span>Información técnica y descripción</span>
                </div>
                <span class="section-badge required-badge">REQUERIDO</span>
            </div>
            <div class="section-content">
                <div class="field-group plataformas-edit-group" id="plataformasEditGroup" style="display:none">
                    <label class="field-label"><i class="fas fa-layer-group"></i> Plataformas afectadas</label>
                    <div class="plataformas-edit-shell">
                        <div class="preset-falla-multi" id="plataformasEditMulti"></div>
                        <div class="field-hint">
                            Podés ajustar las plataformas afectadas. Al tocar estos checks se reconstruirá el contenido
                            automáticamente.
                        </div>
                    </div>
                </div>
                <div class="field-grid two-cols">
                    <div class="field-group">
                        <label class="field-label required" id="netElementFieldLabel">
                            <i class="fas fa-server" id="netElementFieldIcon"></i>
                            <span id="netElementFieldText">Elemento de red / Plataforma</span>
                        </label>
                        <input type="hidden" name="net_element" id="netElementHidden"
                            value="{{ old('net_element', $mensaje->net_element ?? '') }}">
                        <input type="text" class="field-input" id="netElementManualInput"
                            placeholder="Escribí el elemento de red o plataforma"
                            value="{{ old('net_element', $mensaje->net_element ?? '') }}" style="display:none">
                        {{-- Pills para RBS --}}
                        <div class="radio-group" id="netElementPills">
                            @php $netElOld = old('net_element', $mensaje->net_element ?? ''); @endphp
                            @foreach(['2G', '3G', '4G', '5G'] as $tech)
                                <label class="radio-pill net-element-pill">
                                    <input type="checkbox" class="net-element-check" value="{{ $tech }}">
                                    <span class="checkbox-box"
                                        style="flex-shrink: 0; width: 13px; height: 13px; min-width: 13px; margin: 0; padding: 0; border-radius: 4px; display: flex; align-items: center; justify-content: center;"><i
                                            class="fas fa-check" style="font-size:0.5rem;"></i></span>
                                    <span>{{ $tech }}</span>
                                </label>
                            @endforeach
                        </div>
                        {{-- Texto para presets no-RBS (se llena automáticamente) --}}
                        <div class="net-element-preset-display" id="netElementPresetDisplay" style="display:none">
                            <span class="preset-value-badge" id="netElementPresetValue"></span>
                        </div>
                    </div>
                    @if(($grupo ?? 'gdi') === 'mit')
                        <div class="field-group" style="margin-bottom: 1.6rem;">
                            <div class="product-service-header-row"
                                style="display: flex; align-items: center; justify-content: flex-start; gap: 8px; margin-bottom: 8px; flex-wrap: wrap;">
                                <label class="field-label required"
                                    style="margin-bottom: 0; line-height: 1; display: flex; align-items: center; font-size: 0.88rem; font-weight: 600;">
                                    <i class="fas fa-box" style="margin-right: 4px;"></i> Producto - Servicio / Afectación
                                </label>
                                <div class="mit-services-checks-container"
                                    style="display: {{ ($currentPresetKey === 'rbs') ? 'flex' : 'none' }}; align-items: center; gap: 5px; flex-wrap: wrap;">
                                    <i class="fas fa-long-arrow-alt-right"
                                        style="color: var(--text-muted, #6c757d); margin-left: 0.2rem; font-size: 0.9rem;"></i>
                                    @foreach(['Tuenti', 'OMV', 'KITE'] as $servExtra)
                                        <label class="service-checkbox-pill is-checked" data-service="{{ $servExtra }}">
                                            <input type="checkbox" class="product-service-check" value="{{ $servExtra }}"
                                                checked style="display: none;">
                                            <span class="checkbox-box"><i class="fas fa-check"></i></span>
                                            <span class="checkbox-text">{{ $servExtra }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <input type="hidden" name="publishing_group_choice" value="mit">
                                <input type="checkbox" id="chkTuentiProduct" style="display: none;">
                            </div>
                            <textarea name="product" class="field-textarea field-textarea-auto rich-text-source"
                                id="productCustom" rows="2" placeholder="Se completa automaticamente con el preset" required
                                style="min-height: 3rem; padding: .8rem 1rem; font-size: 0.96rem; line-height: 1.35;">{{ old('product', $mensaje->product ?? (($grupo ?? 'gdi') === 'mit' && ($currentPresetKey === 'libre' || !$currentPresetKey) ? '<b>Service Desk Redes (MIT)</b> ' : '')) }}</textarea>
                            <div class="rich-text-shell" id="productRichShell">
                                <div class="rich-text-toolbar" id="productRichToolbar">
                                    <button type="button" class="rich-text-toolbar-btn" id="productBoldBtn"
                                        title="Negrita (Ctrl+B)">
                                        <i class="fas fa-bold"></i>
                                    </button>
                                </div>
                                <div class="field-textarea field-textarea-auto rich-text-editor mit-product-editor"
                                    id="productRichEditor"
                                    style="min-height: 3rem; padding: .8rem 1rem; font-size: 0.96rem; line-height: 1.35;"
                                    contenteditable="true" role="textbox" aria-multiline="true"
                                    data-placeholder="Se autocompleta con elemento de red / plataforma"></div>
                            </div>
                        </div>
                    @else
                        <div class="field-group" style="margin-bottom: 1.35rem;">
                            <div class="product-service-header-row"
                                style="display: flex; align-items: center; justify-content: flex-start; gap: 4px; margin-bottom: 6px;">
                                <label class="field-label required"
                                    style="margin-bottom: 0; line-height: 1; display: flex; align-items: center; font-size: 0.82rem;">
                                    <i class="fas fa-box"></i> Producto - Servicio / Afectacion
                                </label>
                                <div id="tuentiContainer" style="display: none; align-items: center; gap: 4px;">
                                    <i class="fas fa-long-arrow-alt-right"
                                        style="color: var(--text-muted, #6c757d); margin-left: 0.2rem; font-size: 0.9rem;"></i>
                                    <label id="lblTuentiProduct"
                                        style="display: flex; align-items: center; gap: 0.3rem; padding: 0.24rem 0.5rem; margin: 0; cursor: pointer; background: rgba(255,255,255,0.03); border: 1px solid var(--glass-border, rgba(255,255,255,0.1)); border-radius: 7px; transition: var(--transition-smooth); user-select: none;">
                                        <input type="checkbox" id="chkTuentiProduct" style="display: none;">
                                        <span id="boxTuentiProduct" class="checkbox-box"
                                            style="width: 14px; height: 14px; margin: 0;"><i class="fas fa-check"
                                                style="font-size: 0.52rem;"></i></span>
                                        <span id="txtTuentiProduct" class="checkbox-text"
                                            style="font-size: 0.7rem; font-weight: 600; color: var(--text-muted, #6c757d);">Tuenti</span>
                                    </label>
                                </div>
                            </div>
                            <textarea name="product" class="field-textarea field-textarea-auto rich-text-source"
                                id="productCustom" rows="1" placeholder="Se completa automaticamente con el preset" required
                                style="min-height: 3rem; padding: .8rem 1rem; font-size: 0.96rem; line-height: 1.35;">{{ old('product', $mensaje->product ?? '') }}</textarea>
                            <div class="rich-text-shell" id="productRichShell">
                                <div class="rich-text-toolbar" id="productRichToolbar">
                                    <button type="button" class="rich-text-toolbar-btn" id="productBoldBtn"
                                        title="Negrita (Ctrl+B)">
                                        <i class="fas fa-bold"></i>
                                    </button>
                                </div>
                                <div class="field-textarea field-textarea-auto rich-text-editor" id="productRichEditor"
                                    style="min-height: 3rem; padding: .8rem 1rem; font-size: 0.96rem; line-height: 1.35;"
                                    contenteditable="true" role="textbox" aria-multiline="true"
                                    data-placeholder="Se autocompleta con elemento de red / plataforma"></div>
                            </div>
                        </div>
                    @endif
                </div>
                <div class="field-group">
                    <label class="field-label required"><i class="fas fa-stethoscope"></i> Descripción / Síntoma</label>
                    <textarea name="symptom" class="field-textarea field-textarea-auto" rows="3" required
                        placeholder="Se verifican inconvenientes...">{{ old('symptom', $mensaje->symptom ?? '') }}</textarea>
                </div>
            </div>
        </section>
        {{-- Sección 4: Tiempos --}}
        <section class="form-section preset-dependent" id="sectionTiempos"
            style="{{ $modo === 'editar' ? '' : 'display:none' }}">
            <div class="section-header">
                <div class="section-icon"><i class="fas fa-clock"></i></div>
                <div class="section-title">
                    <h2>Fecha y horario</h2>
                    <span>Apertura, estimación y cierre</span>
                </div>
                <span class="section-badge required-badge">REQUERIDO</span>
            </div>
            <div class="section-content">
                <div class="field-group">
                    <label class="field-label required"><i class="fas fa-play"></i> Apertura / Hora de inicio</label>
                    <div class="datetime-split">
                        @php 
                                                        $effStart = $mensaje ? $mensaje->start_time : now();
                            $sDate = $effStart ? $effStart->format('Y-m-d') : now()->format('Y-m-d');
                            $sHour = $effStart ? $effStart->format('H') : now()->format('H');
                            $sMin = $effStart ? $effStart->format('i') : now()->format('i');
                        @endphp
                        <input type="date" class="field-input split-date" id="startDate" required
                            value="{{ old('start_date', $sDate) }}">
                        <div class="split-time-picker">
                            <select class="field-select split-time native-picker-select" id="startHour"
                                aria-hidden="true" tabindex="-1" required>
                                @php $currHour = old('start_hour', $sHour); @endphp
                                @for($i = 0; $i < 24; $i++)
                                    <option value="{{ str_pad($i, 2, '0', STR_PAD_LEFT) }}" {{ $currHour == str_pad($i, 2, '0', STR_PAD_LEFT) ? 'selected' : '' }}>{{ str_pad($i, 2, '0', STR_PAD_LEFT) }} hs
                                    </option>
                                @endfor
                            </select>
                            <div class="preset-picker" id="startHourPicker"></div>
                        </div>
                        <div class="split-time-picker">
                            <select class="field-select split-time native-picker-select" id="startMinute"
                                aria-hidden="true" tabindex="-1" required>
                                @php 
                                    $currMin = old('start_minute', str_pad($sMin, 2, '0', STR_PAD_LEFT));
                                @endphp
                                @for($i = 0; $i < 60; $i++)
                                    <option value="{{ str_pad($i, 2, '0', STR_PAD_LEFT) }}" {{ $currMin == str_pad($i, 2, '0', STR_PAD_LEFT) ? 'selected' : '' }}>{{ str_pad($i, 2, '0', STR_PAD_LEFT) }} min
                                    </option>
                                @endfor
                            </select>
                            <div class="preset-picker" id="startMinutePicker"></div>
                        </div>
                    </div>
                    <input type="hidden" name="start_time" id="startTimeReal">
                </div>
                @php
                    $isCloseAction = ($action ?? 'create') === 'close';
                    $showEstimateControls = $modo === 'crear';
                    $showNoEstimateToggle = !$isCloseAction;
                @endphp
                @if($showEstimateControls || $showNoEstimateToggle)
                    <div class="subsection" style="margin-top:1rem">
                        <span class="subsection-label"><i class="fas fa-hourglass-half"
                                style="color:var(--accent-violet);margin-right:.35rem"></i>
                            {{ $showEstimateControls ? 'Tiempo estimado de solución' : 'Resolución' }}</span>
                        @php
                            $displayResolutionMode = old('no_estimate')
                                ? 'no_estimate'
                                : ($resolutionMode ?? 'estimated_duration');

                            $defaultEstDays = $displayResolutionMode === 'estimated_duration'
                                ? ($mensaje ? ($mensaje->estimated_days ?? 0) : 0)
                                : '';
                            $defaultEstHours = $displayResolutionMode === 'estimated_duration'
                                ? ($mensaje ? ($mensaje->estimated_hours ?? 6) : 6)
                                : '';
                            $defaultEstMin = $displayResolutionMode === 'estimated_duration'
                                ? ($mensaje ? ($mensaje->estimated_minutes ?? 0) : 0)
                                : '';

                            $selectedEstDays = (string) old('estimated_days', $defaultEstDays);
                            $selectedEstHours = (string) old('estimated_hours', $defaultEstHours);
                            $selectedEstMin = (string) old('estimated_minutes', $defaultEstMin);
                        @endphp
                        <div class="estimate-row{{ $showNoEstimateToggle ? ' estimate-row-with-toggle' : '' }}">
                            @if($showEstimateControls)
                                <div class="estimate-field">
                                    <label class="field-label-sm">Días</label>
                                    <div class="estimate-select-wrap">
                                        <select name="estimated_days" class="field-select estimate-select native-picker-select"
                                            id="estDays" aria-hidden="true" tabindex="-1">
                                            <option value="" {{ $selectedEstDays === '' ? 'selected' : '' }}>--</option>
                                            @for($i = 0; $i <= 30; $i++)
                                                <option value="{{ $i }}" {{ (string) $i === $selectedEstDays ? 'selected' : '' }}>
                                                    {{ $i }}</option>
                                            @endfor
                                        </select>
                                        <div class="preset-picker" id="estDaysPicker"></div>
                                    </div>
                                </div>
                                <div class="estimate-field">
                                    <label class="field-label-sm">Horas</label>
                                    <div class="estimate-select-wrap">
                                        <select name="estimated_hours" class="field-select estimate-select native-picker-select"
                                            id="estHours" aria-hidden="true" tabindex="-1">
                                            <option value="" {{ $selectedEstHours === '' ? 'selected' : '' }}>--</option>
                                            @for($i = 0; $i <= 23; $i++)
                                                <option value="{{ $i }}" {{ (string) $i === $selectedEstHours ? 'selected' : '' }}>
                                                    {{ $i }}</option>
                                            @endfor
                                        </select>
                                        <div class="preset-picker" id="estHoursPicker"></div>
                                    </div>
                                </div>
                                <div class="estimate-field">
                                    <label class="field-label-sm">Min</label>
                                    <div class="estimate-select-wrap">
                                        <select name="estimated_minutes"
                                            class="field-select estimate-select native-picker-select" id="estMin"
                                            aria-hidden="true" tabindex="-1">
                                            <option value="" {{ $selectedEstMin === '' ? 'selected' : '' }}>--</option>
                                            @for($i = 0; $i < 60; $i++)
                                                <option value="{{ $i }}" {{ (string) $i === $selectedEstMin ? 'selected' : '' }}>
                                                    {{ $i }}</option>
                                            @endfor
                                        </select>
                                        <div class="preset-picker" id="estMinPicker"></div>
                                    </div>
                                </div>
                            @endif
                            @if($showEstimateControls && $showNoEstimateToggle)
                                <div class="estimate-divider"></div>
                            @endif
                            @if($showNoEstimateToggle)
                                <label class="checkbox-item compact-check" id="noEstimateWrap">
                                    <input type="checkbox" name="no_estimate" value="1" id="noEstimate" {{ old('no_estimate', $mensaje->no_estimate ?? false) ? 'checked' : '' }}>
                                    <span class="checkbox-box"><i class="fas fa-check"></i></span>
                                    <span class="checkbox-text">Sin estimación</span>
                                </label>
                            @endif
                        </div>
                    </div>
                @endif
                <div class="field-group" style="margin-top:1rem">
                    <label class="field-label required"><i class="fas fa-stop"></i> Cierre / Hora de
                        finalización{{ $isCloseAction ? '' : ' estimada' }}</label>
                    <div class="datetime-split">
                        @php 
                                                        $effFinish = $mensaje->finish_time ?? null;
                            $fDate = $effFinish ? $effFinish->format('Y-m-d') : '';
                            $fHour = $effFinish ? $effFinish->format('H') : '';
                            $fMin = $effFinish ? $effFinish->format('i') : '';
                        @endphp
                        <input type="date" class="field-input split-date" id="finishDate"
                            value="{{ old('finish_date', $fDate) }}">
                        <div class="split-time-picker">
                            <select class="field-select split-time native-picker-select" id="finishHour"
                                aria-hidden="true" tabindex="-1">
                                <option value="">--</option>
                                @php $currFHour = old('finish_hour', $fHour); @endphp
                                @for($i = 0; $i < 24; $i++)
                                    <option value="{{ str_pad($i, 2, '0', STR_PAD_LEFT) }}" {{ $currFHour === str_pad($i, 2, '0', STR_PAD_LEFT) ? 'selected' : '' }}>{{ str_pad($i, 2, '0', STR_PAD_LEFT) }} hs
                                    </option>
                                @endfor
                            </select>
                            <div class="preset-picker" id="finishHourPicker"></div>
                        </div>
                        <div class="split-time-picker">
                            <select class="field-select split-time native-picker-select" id="finishMinute"
                                aria-hidden="true" tabindex="-1">
                                <option value="">--</option>
                                @php 
                                    $currFMin = old('finish_minute', $fMin !== '' ? str_pad($fMin, 2, '0', STR_PAD_LEFT) : '');
                                @endphp
                                @for($i = 0; $i < 60; $i++)
                                    <option value="{{ str_pad($i, 2, '0', STR_PAD_LEFT) }}" {{ $currFMin === str_pad($i, 2, '0', STR_PAD_LEFT) ? 'selected' : '' }}>{{ str_pad($i, 2, '0', STR_PAD_LEFT) }} min
                                    </option>
                                @endfor
                            </select>
                            <div class="preset-picker" id="finishMinutePicker"></div>
                        </div>
                    </div>
                    @if($showNoEstimateToggle)
                        <em class="field-exception">* Excepto cuando la duración sea indeterminada</em>
                    @endif
                    <input type="hidden" name="finish_time" id="finishTimeReal">
                </div>
            </div>
        </section>
        {{-- Sección 5: Información adicional --}}
        <section class="form-section preset-dependent" id="sectionInfoAdicional"
            style="{{ $modo === 'editar' ? '' : 'display:none' }}">
            <div class="section-header">
                <div class="section-icon"><i class="fas fa-comment-dots"></i></div>
                <div class="section-title">
                    <h2>Información adicional</h2>
                    <span>Speech, causa e incidencia</span>
                </div>
                <span class="section-badge required-badge">REQUERIDO</span>
            </div>
            <div class="section-content">
                <div class="subsection">
                    <label class="field-label required"><i class="fas fa-microphone"></i> Speech</label>
                    @if(($grupo ?? 'gdi') !== 'mit')
                        <div class="speech-presets" id="speechPresetsRbs">
                            <button type="button" class="speech-btn" data-key="determinar"><i
                                    class="fas fa-question-circle"></i> A determinar</button>
                            <button type="button" class="speech-btn" data-key="transmision"><i
                                    class="fas fa-network-wired"></i> Transmisión</button>
                            <button type="button" class="speech-btn" data-key="climatico"><i class="fas fa-cloud-rain"></i>
                                Climático</button>
                            <button type="button" class="speech-btn" data-key="energia"><i class="fas fa-bolt"></i>
                                Energía</button>
                            <button type="button" class="speech-btn" data-key="fo"><i class="fas fa-scissors"></i> Corte
                                FO</button>
                            <button type="button" class="speech-btn" data-key="core"><i class="fas fa-database"></i>
                                NOC / Core</button>
                        </div>
                    @endif
                    <textarea name="speech" class="field-textarea field-textarea-auto" rows="4" id="speechField"
                        placeholder="Texto del speech para el representante de atención al cliente"
                        required>{{ old('speech', $mensaje->speech ?? '') }}</textarea>
                </div>
                <div class="subsection">
                    <label class="field-label required"><i class="fas fa-search"></i> Causa</label>
                    <textarea name="cause" class="field-textarea field-textarea-auto" rows="2" id="causeField" required
                        placeholder="Corte de fibra óptica / Transmisión / A determinar">{{ old('cause', $mensaje->cause ?? '') }}</textarea>
                </div>
                <div class="subsection" style="border-bottom:none;margin-bottom:0;padding-bottom:0">
                    <div
                        style="display: flex; align-items: center; justify-content: flex-start; gap: 6px; margin-bottom: 6px;">
                        <label class="field-label required"
                            style="margin-bottom: 0; line-height: 1; display: flex; align-items: center;">
                            <i class="fas fa-ticket-alt"></i> Ticket / WO
                        </label>
                        <i class="fas fa-long-arrow-alt-right"
                            style="color: var(--text-muted, #6c757d); margin-left: 0.2rem; font-size: 0.9rem;"></i>
                        <label id="lblSinEvento"
                            style="display: flex; align-items: center; gap: 0.4rem; padding: 0.3rem 0.6rem; margin: 0; cursor: pointer; background: rgba(255,255,255,0.03); border: 1px solid var(--glass-border, rgba(255,255,255,0.1)); border-radius: 8px; transition: var(--transition-smooth); user-select: none;">
                            <input type="checkbox" id="chkSinEvento" style="display: none;">
                            <span id="boxSinEvento" class="checkbox-box"
                                style="width: 16px; height: 16px; margin: 0;"><i class="fas fa-check"
                                    style="font-size: 0.6rem;"></i></span>
                            <span id="txtSinEvento" class="checkbox-text"
                                style="font-size: 0.75rem; font-weight: 600; color: var(--text-muted, #6c757d);">Marcar
                                sin evento</span>
                        </label>
                    </div>
                    <textarea name="incidence" class="field-textarea field-textarea-auto" rows="2" required
                        placeholder="Incidencia GDI">{{ str_replace('No generar Remedy - ', '', old('incidence', $mensaje->incidence ?? '')) }}</textarea>
                </div>
                <em class="field-exception">* Se incluirá por defecto la leyenda "<b>No generar Remedy</b>". Si no
                    existe ticket o WO, simplemente tocar la opción "<b>Marcar sin evento</b>"</em>
            </div>
        </section>
        {{-- Actions --}}
        <div class="form-actions preset-dependent" id="sectionActions"
            style="{{ $modo === 'editar' ? '' : 'display:none' }}">
            @if(isset($isModal) && $isModal)
                <button type="button" class="btn-secondary"
                    onclick="if(window.parent && typeof window.parent.closeEditModal === 'function') window.parent.closeEditModal(); else window.close();">
                    <i class="fas fa-times"></i> Cancelar
                </button>
            @else
                <a href="{{ $returnToUrl ?? route('lista-mensajes.index') }}" class="btn-secondary">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            @endif
            <button type="submit" class="btn-primary" id="btnSubmit">
                <i class="fas fa-paper-plane"></i>
                @if(isset($action) && $action === 'close')
                    Enviar cierre
                @else
                    {{ $modo === 'crear' ? 'Generar mensaje' : 'Enviar actualización' }}
                @endif
            </button>
        </div>
    </form>
    {{-- Loading Overlay --}}
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-card">
            <div class="loading-icon"><i class="fas fa-broadcast-tower"></i></div>
            <h3 id="loadingTitle">Generando evento</h3>
            <p id="loadingSubtitle">Conectando con el servidor de LMSJ...</p>
            <div class="loading-steps" id="loadingSteps">
                <div class="load-step active" data-step="1">
                    <div class="step-dot"><i class="fas fa-check"></i></div>
                    <span>Validar</span>
                </div>
                <div class="step-line"></div>
                <div class="load-step" data-step="2">
                    <div class="step-dot"><i class="fas fa-check"></i></div>
                    <span>Guardar</span>
                </div>
                <div class="step-line"></div>
                <div class="load-step" data-step="3">
                    <div class="step-dot"><i class="fas fa-check"></i></div>
                    <span>LMSJ</span>
                </div>
                <div class="step-line"></div>
                <div class="load-step" data-step="4">
                    <div class="step-dot"><i class="fas fa-check"></i></div>
                    <span>Listo</span>
                </div>
            </div>
            <div class="progress-bar-wrap">
                <div class="progress-bar" id="loadingProgress"></div>
            </div>
            <span class="loading-status" id="loadingStatusText">Iniciando conexión...</span>
        </div>
    </div>
    {{-- Result Modal --}}
    <div class="result-modal-overlay" id="resultModal">
        <div class="result-modal-card">
            <div class="result-icon-wrap" id="resultIconWrap">
                <i class="fas fa-check" id="resultIcon"></i>
            </div>
            <h3 id="resultTitle">Evento creado</h3>
            <p id="resultMessage"></p>
            <div class="result-event-id" id="resultEventId" style="display:none">
                <span class="event-id-label">Número de lista</span>
                <span class="event-id-value" id="resultEventIdValue"></span>
            </div>
            <button class="result-btn" id="resultBtn">
                <i class="fas fa-arrow-right"></i> Continuar
            </button>
        </div>
    </div>

    {{-- Confirm Modal --}}
    <div class="result-modal-overlay" id="confirmModal">
        <div class="result-modal-card">
            <div class="result-icon-wrap" id="confirmIconWrap">
                <i class="fas fa-question" id="confirmIcon"></i>
            </div>
            <h3 id="confirmTitle">¿Confirmar?</h3>
            <p id="confirmMessage"></p>
            <div style="display: flex; gap: 1rem; width: 100%; margin-top: 2rem;">
                <button class="btn-secondary" id="confirmCancelBtn" style="flex: 1; justify-content: center;">
                    <i class="fas fa-times"></i> Cancelar
                </button>
                <button class="btn-primary" id="confirmSubmitBtn" style="flex: 1; justify-content: center;">
                    Confirmar
                </button>
            </div>
        </div>
    </div>
</div>
@stop
@section('css')
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root {
        --bg-gradient-start: #0f0c29;
        --bg-gradient-mid: #302b63;
        --bg-gradient-end: #24243e;
        --glass-bg: rgba(255, 255, 255, 0.08);
        --glass-border: rgba(255, 255, 255, 0.15);
        --glass-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.37);
        --surface: rgba(255, 255, 255, 0.08);
        --surface-hover: rgba(255, 255, 255, 0.12);
        --border: rgba(255, 255, 255, 0.15);
        --border-focus: #a855f7;
        --text-primary: #ffffff;
        --text-secondary: rgba(255, 255, 255, 0.7);
        --text-muted: rgba(255, 255, 255, 0.5);
        --text-placeholder: rgba(255, 255, 255, 0.4);
        --primary: #3b82f6;
        --primary-light: #60a5fa;
        --accent-primary: #3b82f6;
        --accent-violet: #a855f7;
        --success: #00d68f;
        --error: #ff3d71;
        --warning: #ffaa00;
        --font-main: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        --transition-smooth: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    }

    *:not(html):not(body)::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }

    *:not(html):not(body)::-webkit-scrollbar-track {
        background: transparent;
    }

    *:not(html):not(body)::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.1);
        border-radius: 10px;
    }

    *:not(html):not(body)::-webkit-scrollbar-thumb:hover {
        background: rgba(168, 85, 247, 0.35);
    }

    *:not(html):not(body) {
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.1) transparent;
    }

    html,
    body {
        color-scheme: dark;
        scrollbar-width: auto;
        scrollbar-color: auto;
    }

    .animated-bg {
        position: fixed;
        inset: 0;
        background: linear-gradient(135deg, var(--bg-gradient-start) 0%, var(--bg-gradient-mid) 50%, var(--bg-gradient-end) 100%);
        z-index: 0;
    }

    .animated-bg::before {
        content: '';
        position: absolute;
        inset: 0;
        background: radial-gradient(circle at 20% 80%, rgba(120, 119, 198, 0.3) 0%, transparent 50%),
            radial-gradient(circle at 80% 20%, rgba(168, 85, 247, 0.2) 0%, transparent 50%),
            radial-gradient(circle at 40% 40%, rgba(59, 130, 246, 0.15) 0%, transparent 40%);
        animation: bgPulse 8s ease-in-out infinite alternate;
    }

    /* Loading Overlay */
    .loading-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 12, 41, 0.85);
        backdrop-filter: blur(12px);
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.4s ease;
    }

    .loading-overlay.active {
        opacity: 1;
        pointer-events: auto;
    }

    .loading-card {
        background: rgba(255, 255, 255, 0.05);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 24px;
        padding: 2.5rem 3rem;
        text-align: center;
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.5), inset 0 0 0 1px rgba(255, 255, 255, 0.05);
        max-width: 400px;
        width: 90%;
        transform: translateY(20px) scale(0.95);
        transition: transform 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }

    .loading-overlay.active .loading-card {
        transform: translateY(0) scale(1);
    }

    .loading-icon {
        width: 70px;
        height: 70px;
        margin: 0 auto 1.5rem;
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        border-radius: 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.8rem;
        color: white;
        box-shadow: 0 10px 25px rgba(168, 85, 247, 0.4);
        position: relative;
    }

    .loading-icon::before {
        content: '';
        position: absolute;
        inset: -5px;
        border-radius: 22px;
        border: 2px solid rgba(168, 85, 247, 0.5);
        animation: ping 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
    }

    @keyframes ping {

        75%,
        100% {
            transform: scale(1.3);
            opacity: 0;
        }
    }

    .loading-card h3 {
        color: white;
        font-size: 1.4rem;
        font-weight: 700;
        margin: 0 0 0.5rem 0;
    }

    .loading-card p {
        color: var(--text-secondary);
        font-size: 0.95rem;
        margin: 0 0 1.5rem 0;
    }

    .progress-bar-wrap {
        height: 6px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 6px;
        overflow: hidden;
        margin-bottom: 0.75rem;
        position: relative;
    }

    .progress-bar {
        height: 100%;
        width: 0%;
        background: linear-gradient(90deg, var(--accent-primary), var(--accent-violet));
        border-radius: 6px;
        transition: width 0.3s ease;
        position: relative;
    }

    .progress-bar::after {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        bottom: 0;
        right: 0;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
        animation: shimmer 1.5s infinite linear;
    }

    @keyframes shimmer {
        0% {
            transform: translateX(-100%);
        }

        100% {
            transform: translateX(100%);
        }
    }

    .loading-status {
        display: block;
        font-size: 0.8rem;
        color: var(--text-muted);
        font-weight: 500;
    }

    /* Step indicators */
    .loading-steps {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0;
        margin-bottom: 1.5rem;
    }

    .load-step {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.4rem;
        position: relative;
    }

    .load-step span {
        font-size: 0.7rem;
        color: var(--text-muted);
        font-weight: 500;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        transition: color 0.4s ease;
    }

    .step-dot {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        border: 2px solid rgba(255, 255, 255, 0.15);
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        background: rgba(255, 255, 255, 0.03);
    }

    .step-dot i {
        font-size: 0.6rem;
        color: transparent;
        transition: all 0.3s ease;
    }

    .load-step.active .step-dot {
        border-color: var(--accent-violet);
        background: rgba(168, 85, 247, 0.15);
        box-shadow: 0 0 15px rgba(168, 85, 247, 0.3);
        animation: stepPulse 1.5s ease-in-out infinite;
    }

    .load-step.active span {
        color: var(--accent-violet);
    }

    .load-step.done .step-dot {
        border-color: var(--success);
        background: rgba(0, 214, 143, 0.2);
        box-shadow: 0 0 12px rgba(0, 214, 143, 0.3);
        animation: none;
    }

    .load-step.done .step-dot i {
        color: var(--success);
    }

    .load-step.done span {
        color: var(--success);
    }

    @keyframes stepPulse {

        0%,
        100% {
            box-shadow: 0 0 15px rgba(168, 85, 247, 0.3);
        }

        50% {
            box-shadow: 0 0 25px rgba(168, 85, 247, 0.5);
        }
    }

    .step-line {
        width: 30px;
        height: 2px;
        background: rgba(255, 255, 255, 0.1);
        margin: 0 0.3rem;
        margin-bottom: 1.2rem;
        border-radius: 2px;
        position: relative;
        overflow: hidden;
        transition: background 0.4s ease;
    }

    .step-line.filled {
        background: linear-gradient(90deg, var(--success), var(--accent-violet));
    }

    .loading-icon.spinning i {
        animation: iconSpin 1.2s linear infinite;
    }

    @keyframes iconSpin {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(360deg);
        }
    }

    /* Result Modal */
    .result-modal-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 12, 41, 0.9);
        backdrop-filter: blur(16px);
        z-index: 10000;
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.4s ease;
    }

    .result-modal-overlay.active {
        opacity: 1;
        pointer-events: auto;
    }

    .result-modal-card {
        background: rgba(255, 255, 255, 0.06);
        border: 1px solid rgba(255, 255, 255, 0.12);
        border-radius: 28px;
        padding: 2.5rem 3rem;
        text-align: center;
        box-shadow: 0 25px 60px rgba(0, 0, 0, 0.5), inset 0 0 0 1px rgba(255, 255, 255, 0.05);
        max-width: 420px;
        width: 90%;
        transform: translateY(30px) scale(0.9);
        transition: transform 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }

    .result-modal-overlay.active .result-modal-card {
        transform: translateY(0) scale(1);
    }

    .result-icon-wrap {
        width: 80px;
        height: 80px;
        border-radius: 50%;
        margin: 0 auto 1.5rem;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2rem;
        color: white;
        position: relative;
    }

    .result-icon-wrap.success {
        background: linear-gradient(135deg, #00d68f, #00b87c);
        box-shadow: 0 10px 30px rgba(0, 214, 143, 0.4);
    }

    .result-icon-wrap.error {
        background: linear-gradient(135deg, #ff3d71, #db2c66);
        box-shadow: 0 10px 30px rgba(255, 61, 113, 0.4);
    }

    .result-icon-wrap.warning {
        background: linear-gradient(135deg, #ffaa00, #e69500);
        box-shadow: 0 10px 30px rgba(255, 170, 0, 0.4);
    }

    .result-icon-wrap.info {
        background: linear-gradient(135deg, #ff7300, #ff5e0066);
        box-shadow: 0 10px 30px rgba(14, 165, 233, 0.4);
    }

    .result-icon-wrap.violet {
        background: linear-gradient(135deg, #a855f7, #6d28d9);
        box-shadow: 0 10px 30px rgba(168, 85, 247, 0.4);
    }

    .result-icon-wrap::after {
        content: '';
        position: absolute;
        inset: -6px;
        border-radius: 50%;
        border: 2px solid currentColor;
        opacity: 0.3;
        animation: resultPing 1.5s ease-out 1;
    }

    @keyframes resultPing {
        0% {
            transform: scale(1);
            opacity: 0.4;
        }

        100% {
            transform: scale(1.4);
            opacity: 0;
        }
    }

    .result-modal-card h3 {
        color: white;
        font-size: 1.5rem;
        font-weight: 700;
        margin: 0 0 0.6rem;
    }

    .result-modal-card p {
        color: var(--text-secondary);
        font-size: 0.95rem;
        margin: 0 0 1.5rem;
        line-height: 1.5;
    }

    .result-event-id {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.3rem;
        margin-bottom: 1.5rem;
        padding: 1rem;
        background: rgba(255, 255, 255, 0.05);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 16px;
    }

    .event-id-label {
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.1em;
        color: var(--text-muted);
        font-weight: 600;
    }

    .event-id-value {
        font-size: 1.6rem;
        font-weight: 800;
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        background-clip: text;
    }

    .event-id-value.no-id {
        font-size: 0.95rem;
        -webkit-text-fill-color: var(--warning);
        background: none;
        font-weight: 600;
    }

    .result-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.85rem 2rem;
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        color: white;
        font-size: 0.95rem;
        font-weight: 600;
        font-family: var(--font-main);
        border: none;
        border-radius: 14px;
        cursor: pointer;
        transition: all 0.3s ease;
        box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);
    }

    .result-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(168, 85, 247, 0.5);
    }

    @keyframes bgPulse {
        0% {
            opacity: .5;
            transform: scale(1)
        }

        100% {
            opacity: 1;
            transform: scale(1.1)
        }
    }

    .floating-particles {
        position: fixed;
        inset: 0;
        z-index: 1;
        pointer-events: none;
    }

    .content-wrapper {
        background: linear-gradient(135deg, var(--bg-gradient-start) 0%, var(--bg-gradient-mid) 50%, var(--bg-gradient-end) 100%) !important;
        min-height: 100vh;
        font-family: var(--font-main);
        position: relative;
        overflow-x: hidden;
    }

    .content {
        position: relative;
        z-index: 2;
        padding: 0 !important;
    }

    .main-header,
    .content-header,
    .main-footer {
        display: none !important;
    }

    .main-sidebar {
        z-index: 1000;
    }

    /* Sidebar */
    .sidebar-hint {
        display: none;
        position: fixed;
        left: 0;
        top: 50%;
        transform: translateY(-50%);
        z-index: 998;
        cursor: pointer;
    }

    .hint-pill {
        width: 20px;
        height: 55px;
        background: linear-gradient(180deg, var(--accent-primary), var(--accent-violet));
        border-radius: 0 12px 12px 0;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 15px rgba(168, 85, 247, 0.3);
        transition: var(--transition-smooth);
    }

    .sidebar-hint:hover .hint-pill {
        width: 24px;
    }

    .hint-pill i {
        color: #fff;
        font-size: .65rem;
    }

    .hint-tooltip {
        background: var(--bg-gradient-mid);
        border: 1px solid var(--glass-border);
        color: #fff;
        padding: .5rem .85rem;
        border-radius: 10px;
        font-size: .8rem;
        margin-left: 12px;
        opacity: 0;
        transform: translateX(-10px);
        transition: var(--transition-smooth);
    }

    .sidebar-hint:hover .hint-tooltip {
        opacity: 1;
        transform: translateX(0);
    }

    body.sidebar-collapse .sidebar-hint {
        display: flex;
    }

    .sidebar-trigger {
        position: fixed;
        left: 0;
        top: 0;
        width: 18px;
        height: 100vh;
        z-index: 997;
        display: none;
    }

    body.sidebar-collapse .sidebar-trigger {
        display: block;
    }

    .wo-create-container {
        zoom: 0.95;
        position: relative;
        z-index: 2;
        @if(isset($isModal) && $isModal)
            padding: 1rem;
            padding-bottom: 5vh;
            background: transparent;
        @else max-width: 1400px;
            margin: 0 auto;
            padding: 0.6rem 1.5rem 2rem;
        @endif
    }

    .create-header {
        display: grid;
        grid-template-columns: 1fr auto 1fr;
        align-items: center;
        margin-bottom: 0.5rem;
        padding: 1.5rem 2rem;
        background: var(--glass-bg);
        backdrop-filter: blur(20px);
        border: 1px solid var(--glass-border);
        border-radius: 20px;
        box-shadow: var(--glass-shadow);
        animation: fadeSlideIn .6s ease-out;
    }

    @keyframes fadeSlideIn {
        from {
            opacity: 0;
            transform: translateY(-20px)
        }

        to {
            opacity: 1;
            transform: translateY(0)
        }
    }

    .back-link {
        width: 46px;
        height: 46px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid var(--glass-border);
        border-radius: 14px;
        color: var(--text-secondary);
        transition: var(--transition-smooth);
        --transition-smooth: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        text-decoration: none;
    }

    .back-link:hover {
        background: rgba(255, 255, 255, 0.15);
        color: var(--text-primary);
        transform: translateX(-3px);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
    }

    .hero-icon {
        position: relative;
        width: 58px;
        height: 58px;
        background: rgba(255, 255, 255, 0.08);
        backdrop-filter: blur(15px);
        -webkit-backdrop-filter: blur(15px);
        border: 1px solid rgba(255, 255, 255, 0.15);
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--accent-violet);
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        animation: iconFloat 3s ease-in-out infinite;
        flex-shrink: 0;
    }

    .hero-icon i {
        font-size: 1.5rem !important;
    }

    @keyframes iconFloat {

        0%,
        100% {
            transform: translateY(0)
        }

        50% {
            transform: translateY(-5px)
        }
    }

    .header-title-block {
        text-align: center;
    }

    .header-title-block h1 {
        font-size: 1.75rem;
        font-weight: 800;
        color: var(--text-primary);
        margin: 0;
        text-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
    }

    .header-subtitle {
        font-size: .9rem;
        color: var(--text-secondary);
        display: block;
    }

    .content-wrapper:not(.light-theme) .header-title-block h1 {
        color: #ffffff;
        text-shadow: 0 0 18px rgba(168, 85, 247, 0.35);
    }

    .content-wrapper:not(.light-theme) .header-subtitle {
        color: rgba(255, 255, 255, 0.68);
    }

    .inc-badge {
        display: flex;
        align-items: center;
        gap: .5rem;
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        color: white;
        padding: .6rem 1.25rem;
        border-radius: 10px;
        font-weight: 600;
        font-size: .85rem;
        box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);
    }

    /* Alerts */
    .alert-box {
        display: flex;
        align-items: center;
        gap: .75rem;
        padding: 1rem 1.25rem;
        border-radius: 16px;
        margin-bottom: 0.75rem;
        font-weight: 500;
        backdrop-filter: blur(10px);
    }

    .alert-error {
        background: rgba(255, 61, 113, 0.15);
        border: 1px solid rgba(255, 61, 113, 0.3);
        color: #ff8fa6;
    }

    /* Sections */
    .form-section {
        background: var(--glass-bg);
        backdrop-filter: blur(20px);
        border: 1px solid var(--glass-border);
        border-radius: 20px;
        margin-bottom: 1.5rem;
        overflow: visible;
        box-shadow: var(--glass-shadow);
        transition: var(--transition-smooth);
        animation: fadeSlideUp .6s ease-out backwards;
        position: relative;
        z-index: 1;
        isolation: isolate;
    }

    .form-section.is-picker-open,
    .form-section.is-picker-open:hover {
        z-index: 12000 !important;
        overflow: visible;
        transform: none !important;
    }

    .section-content,
    .subsection,
    .field-group,
    .datetime-split,
    .split-time-picker,
    .location-province-control,
    .estimate-select-wrap {
        position: relative;
        overflow: visible;
    }

    .preset-picker {
        position: relative;
        z-index: 10;
        isolation: isolate;
    }

    .preset-picker.is-open {
        z-index: 12010 !important;
    }

    .preset-picker-menu {
        z-index: 12020 !important;
    }

    .form-section:hover {
        z-index: 2;
    }

    .form-section.is-picker-open {
        z-index: 12000 !important;
    }

    .form-section:nth-child(1) {
        animation-delay: .1s;
    }

    .form-section:nth-child(2) {
        animation-delay: .2s;
    }

    .form-section:nth-child(3) {
        animation-delay: .3s;
    }

    .form-section:nth-child(4) {
        animation-delay: .4s;
    }

    .form-section:nth-child(5) {
        animation-delay: .5s;
    }

    .form-section:hover:not(.is-picker-open) {
        transform: translateY(-4px);
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.4);
        border-color: rgba(255, 255, 255, 0.25);
    }

    body.has-open-picker .form-section:not(.is-picker-open) {
        z-index: 1 !important;
    }

    body.has-open-picker .form-section:hover:not(.is-picker-open) {
        transform: none;
        box-shadow: var(--glass-shadow);
        border-color: var(--glass-border);
        z-index: 1 !important;
    }

    @keyframes fadeSlideUp {
        from {
            opacity: 0;
            transform: translateY(30px)
        }

        to {
            opacity: 1;
            transform: translateY(0)
        }
    }

    .section-header {
        display: flex;
        align-items: center;
        gap: .75rem;
        padding: 0.85rem 1.25rem;
        background: rgba(0, 0, 0, 0.2);
        border-bottom: 1px solid var(--glass-border);
        border-radius: 20px 20px 0 0;
    }

    .section-icon {
        width: 34px;
        height: 34px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        border-radius: 8px;
        color: white;
        font-size: 0.9rem;
        transition: var(--transition-smooth);
        box-shadow: 0 4px 12px rgba(59, 130, 246, 0.25);
    }

    .section-header:hover .section-icon {
        transform: scale(1.15) rotate(8deg);
        box-shadow: 0 8px 25px rgba(168, 85, 247, 0.5);
    }

    .section-title {
        flex: 1;
        margin-top: 0.06rem;
    }

    .section-title h2 {
        font-size: 1rem;
        font-weight: 700;
        color: #fff;
        margin: 0;
        margin-top: 0.2rem;
        margin-bottom: -0.2rem;
    }

    .section-title span {
        font-size: .8rem;
        color: var(--text-secondary);
    }

    .section-badge {
        font-size: .7rem;
        font-weight: 600;
        padding: .3rem .6rem;
        border-radius: 6px;
        text-transform: uppercase;
        letter-spacing: .05em;
    }

    .required-badge {
        background: rgba(168, 85, 247, 0.2);
        color: #c084fc;
    }

    .optional-badge {
        background: rgba(148, 163, 184, 0.2);
        color: var(--text-muted);
    }

    .section-content {
        padding: 1.5rem;
        border-radius: 0 0 20px 20px;
        position: relative;
        z-index: 1;
    }

    #sectionSwapUpload {
        border-color: rgba(52, 211, 153, .28);
        background: linear-gradient(145deg, rgba(16, 185, 129, .08), rgba(59, 130, 246, .06)), var(--glass-bg);
    }

    #sectionSwapUpload .section-icon {
        background: linear-gradient(135deg, #10b981, #0ea5e9);
        box-shadow: 0 5px 18px rgba(16, 185, 129, .28);
    }

    .swap-import-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1.5rem;
        margin-bottom: 1.25rem;
    }

    .swap-import-eyebrow {
        display: block;
        margin-bottom: .25rem;
        color: #6ee7b7;
        font-size: .7rem;
        font-weight: 800;
        letter-spacing: .12em;
        text-transform: uppercase;
    }

    .swap-import-heading h3 {
        margin: 0 0 .35rem;
        color: #fff;
        font-size: 1.12rem;
        font-weight: 800;
    }

    .swap-import-heading p {
        max-width: 690px;
        margin: 0;
        color: var(--text-secondary);
        font-size: .84rem;
        line-height: 1.55;
    }

    .swap-import-format {
        min-width: 95px;
        padding: .7rem .8rem;
        border: 1px solid rgba(110, 231, 183, .24);
        border-radius: 14px;
        background: rgba(15, 23, 42, .34);
        text-align: center;
    }

    .swap-import-format i {
        display: block;
        margin-bottom: .25rem;
        color: #34d399;
        font-size: 1.25rem;
    }

    .swap-import-format span {
        display: block;
        color: var(--text-muted);
        font-size: .62rem;
        text-transform: uppercase;
    }

    .swap-import-format strong {
        color: #d1fae5;
        font-size: .78rem;
        letter-spacing: .05em;
    }

    .swap-upload-zone {
        position: relative;
        min-height: 178px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1.35rem;
        overflow: hidden;
        border: 1.5px dashed rgba(148, 163, 184, .45);
        border-radius: 18px;
        background: rgba(15, 23, 42, .3);
        cursor: pointer;
        transition: border-color .2s ease, background .2s ease, transform .2s ease, box-shadow .2s ease;
    }

    .swap-upload-zone::before {
        content: '';
        position: absolute;
        inset: 0;
        pointer-events: none;
        background: radial-gradient(circle at 50% 0%, rgba(52, 211, 153, .12), transparent 58%);
    }

    .swap-upload-zone:hover,
    .swap-upload-zone:focus-visible,
    .swap-upload-zone.is-dragging {
        outline: none;
        border-color: #34d399;
        background: rgba(16, 185, 129, .09);
        box-shadow: 0 0 0 4px rgba(16, 185, 129, .1), 0 18px 35px rgba(2, 6, 23, .18);
        transform: translateY(-2px);
    }

    .swap-upload-zone.has-file {
        min-height: 128px;
        border-style: solid;
        border-color: rgba(52, 211, 153, .55);
        background: linear-gradient(135deg, rgba(16, 185, 129, .13), rgba(14, 165, 233, .08));
    }

    .swap-upload-zone.has-error {
        border-color: rgba(251, 113, 133, .7);
        background: rgba(244, 63, 94, .08);
    }

    .swap-upload-zone.is-uploading {
        pointer-events: none;
        opacity: .72;
    }

    .swap-file-native {
        position: absolute;
        width: 1px;
        height: 1px;
        opacity: 0;
        pointer-events: none;
    }

    .swap-upload-empty,
    .swap-upload-selected {
        position: relative;
        z-index: 1;
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 1rem;
    }

    .swap-upload-empty[hidden],
    .swap-upload-selected[hidden],
    .swap-file-error[hidden] {
        display: none !important;
    }

    .swap-upload-icon,
    .swap-selected-icon {
        width: 58px;
        height: 58px;
        flex: 0 0 58px;
        display: grid;
        place-items: center;
        border-radius: 17px;
        color: #a7f3d0;
        background: linear-gradient(135deg, rgba(16, 185, 129, .25), rgba(14, 165, 233, .2));
        box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .09);
        font-size: 1.4rem;
    }

    .swap-selected-icon {
        color: #34d399;
        background: rgba(16, 185, 129, .16);
    }

    .swap-upload-copy,
    .swap-selected-copy {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    .swap-upload-copy strong,
    .swap-selected-copy strong {
        color: #f8fafc;
        font-size: 1rem;
        font-weight: 800;
        overflow-wrap: anywhere;
    }

    .swap-upload-copy span,
    .swap-selected-copy span {
        color: var(--text-secondary);
        font-size: .82rem;
    }

    .swap-upload-copy b {
        color: #6ee7b7;
    }

    .swap-upload-copy small {
        margin-top: .35rem;
        color: var(--text-muted);
        font-size: .7rem;
    }

    .swap-selected-copy b {
        color: #a7f3d0;
    }

    .swap-file-remove {
        width: 36px;
        height: 36px;
        flex: 0 0 36px;
        margin-left: auto;
        border: 1px solid rgba(255, 255, 255, .12);
        border-radius: 10px;
        color: #cbd5e1;
        background: rgba(15, 23, 42, .38);
        cursor: pointer;
        transition: .2s ease;
    }

    .swap-file-remove:hover {
        color: #fecdd3;
        border-color: rgba(251, 113, 133, .45);
        background: rgba(244, 63, 94, .13);
    }

    .swap-file-error {
        position: absolute;
        z-index: 2;
        right: 1rem;
        bottom: .65rem;
        left: 1rem;
        color: #fecdd3;
        font-size: .72rem;
        font-weight: 700;
        text-align: center;
    }

    .swap-upload-requirements {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .75rem;
        margin-top: .9rem;
    }

    .swap-upload-requirements>div {
        display: flex;
        align-items: flex-start;
        gap: .65rem;
        padding: .8rem;
        border: 1px solid rgba(255, 255, 255, .08);
        border-radius: 12px;
        background: rgba(15, 23, 42, .2);
    }

    .swap-upload-requirements i {
        margin-top: .12rem;
        color: #38bdf8;
    }

    .swap-upload-requirements span {
        display: flex;
        flex-direction: column;
        color: var(--text-muted);
        font-size: .67rem;
        line-height: 1.4;
    }

    .swap-upload-requirements strong {
        color: #e2e8f0;
        font-size: .74rem;
    }

    .swap-import-note {
        display: flex;
        align-items: center;
        gap: .75rem;
        margin-top: .9rem;
        padding: .85rem 1rem;
        border: 1px solid rgba(96, 165, 250, .23);
        border-radius: 12px;
        color: #bfdbfe;
        background: rgba(59, 130, 246, .09);
        font-size: .78rem;
    }

    .swap-import-note i {
        color: #60a5fa;
        font-size: 1rem;
    }

    @media (max-width: 760px) {
        .swap-import-heading {
            align-items: flex-start;
        }

        .swap-import-format {
            display: none;
        }

        .swap-upload-requirements {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 520px) {
        .swap-upload-zone {
            min-height: 205px;
        }

        .swap-upload-empty {
            flex-direction: column;
            text-align: center;
        }

        .swap-upload-selected {
            align-items: flex-start;
        }
    }

    /* Fields */
    .field-grid {
        display: grid;
        gap: 1.25rem;
        margin-bottom: 1.25rem;
    }

    .field-grid>* {
        min-width: 0;
    }

    .field-grid.two-cols {
        grid-template-columns: 1fr 1fr;
    }

    .field-grid.three-cols {
        grid-template-columns: repeat(3, 1fr);
    }

    .field-group {
        margin-bottom: 0;
        min-width: 0;
    }

    .field-label {
        display: flex;
        align-items: center;
        gap: .5rem;
        font-size: .9rem;
        font-weight: 600;
        color: var(--text-secondary);
        margin-bottom: .5rem;
    }

    .field-label i {
        color: var(--accent-violet);
    }

    .field-label.required::after {
        content: '*';
        color: var(--error);
        margin-left: .25rem;
    }

    .field-label-sm {
        font-size: .75rem;
        color: var(--text-muted);
        margin-bottom: .375rem;
        display: block;
    }

    .field-input,
    .field-select,
    .field-textarea {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        display: block;
        box-sizing: border-box;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid var(--glass-border);
        border-radius: 12px;
        padding: .85rem 1rem;
        font-size: .95rem;
        font-family: var(--font-main);
        color: #fff;
        transition: var(--transition-smooth);
    }

    .field-input::placeholder,
    .field-textarea::placeholder {
        color: var(--text-placeholder);
    }

    .field-input:focus,
    .field-select:focus,
    .field-textarea:focus {
        outline: none;
        border-color: var(--accent-violet);
        background: rgba(255, 255, 255, 0.12);
        box-shadow: 0 0 0 3px rgba(168, 85, 247, 0.2), 0 0 20px rgba(168, 85, 247, 0.08);
    }

    .field-textarea-auto {
        overflow: hidden;
        resize: none;
        min-height: 4.5rem;
        max-height: 16rem;
        overflow-wrap: anywhere;
        word-wrap: break-word;
        transition: height .2s ease, border-color .4s, background .4s, box-shadow .4s;
    }

    .field-textarea-auto.overflowing {
        overflow-y: auto;
    }

    .rich-text-source {
        position: absolute;
        left: -9999px;
        width: 1px;
        height: 1px;
        opacity: 0;
        pointer-events: none;
    }

    .rich-text-shell {
        position: relative;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow: hidden;
        border-radius: 12px;
    }

    .rich-text-toolbar {
        position: absolute;
        top: 0;
        left: 0;
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        padding: .3rem;
        background: rgba(15, 12, 41, 0.92);
        border: 1px solid rgba(168, 85, 247, 0.28);
        border-radius: 10px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.28);
        opacity: 0;
        transform: translate(-50%, calc(-100% - 12px));
        pointer-events: none;
        transition: opacity .2s ease, transform .2s ease;
        z-index: 10020;
        width: fit-content;
    }

    .rich-text-toolbar.is-visible {
        opacity: 1;
        transform: translate(-50%, calc(-100% - 12px));
        pointer-events: auto;
    }

    .rich-text-toolbar.is-below {
        transform: translate(-50%, 0);
    }

    .rich-text-toolbar-btn {
        width: 34px;
        height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.14);
        border-radius: 9px;
        color: #fff;
        cursor: pointer;
        transition: var(--transition-smooth);
    }

    .rich-text-toolbar-btn:hover,
    .rich-text-toolbar-btn:focus {
        outline: none;
        background: rgba(168, 85, 247, 0.18);
        border-color: rgba(168, 85, 247, 0.42);
        color: #d8b4fe;
        transform: translateY(-1px);
    }

    .rich-text-editor {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        display: block;
        box-sizing: border-box;
        min-height: 5.5rem;
        padding: 1rem 1.15rem;
        font-size: 0.96rem;
        line-height: 1.5;
        white-space: pre-wrap;
        word-break: break-word;
        overflow-wrap: anywhere;
        word-wrap: break-word;
        overflow-x: hidden;
        overflow-y: hidden;
    }

    .rich-text-editor:focus {
        outline: none;
    }

    .rich-text-editor.is-empty::before {
        content: attr(data-placeholder);
        color: var(--text-placeholder);
        pointer-events: none;
    }

    .rich-text-editor b,
    .rich-text-editor strong {
        color: #fff;
        font-weight: 700;
    }

    input[type="datetime-local"] {
        color: var(--text-primary);
        background-color: rgba(0, 0, 0, 0.3);
    }

    input[type="datetime-local"]::-webkit-calendar-picker-indicator {
        filter: brightness(0) invert(1);
        opacity: 1;
        cursor: pointer;
    }

    .field-select {
        -webkit-appearance: none;
        appearance: none;
        background-color: rgba(255, 255, 255, 0.08) !important;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='%23a855f7' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right .85rem center;
        background-size: 12px;
        padding-right: 2.5rem;
        cursor: pointer;
        max-width: 100%;
        box-sizing: border-box;
    }

    .field-select::-webkit-scrollbar {
        width: 8px;
    }

    .field-select::-webkit-scrollbar-track {
        background: #1a0e1c;
    }

    .field-select::-webkit-scrollbar-thumb {
        background: rgba(168, 85, 247, 0.6);
        border-radius: 4px;
    }

    .field-select::-webkit-scrollbar-thumb:hover {
        background: rgba(168, 85, 247, 0.9);
    }

    .field-select {
        scrollbar-color: rgba(168, 85, 247, 0.6) #1a0e1c;
        scrollbar-width: thin;
    }

    .field-select option {
        background: #2c1e2e;
        color: #fff;
    }

    .field-select optgroup {
        background: #1a0e1c;
        color: #c084fc;
        font-weight: 700;
        font-style: normal;
        padding: 1.25rem 0.5rem 0.75rem 0.5rem !important;
        font-size: .85rem;
        letter-spacing: .02em;
    }

    .field-select optgroup option {
        background: #2c1e2e;
        color: #fff;
        font-weight: 400;
        padding: .6rem .75rem !important;
    }

    .field-select.native-picker-select {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: 0;
        border: 0;
        opacity: 0;
        pointer-events: none;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        clip-path: inset(50%);
        white-space: nowrap;
        -webkit-appearance: auto;
        appearance: auto;
        background: none !important;
    }

    .preset-picker {
        position: relative;
        width: 100%;
    }

    .preset-picker.is-open {
        z-index: 12010 !important;
    }

    .preset-picker-trigger {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .8rem;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid var(--glass-border);
        border-radius: 12px;
        padding: .85rem 1rem;
        font-size: .95rem;
        font-family: var(--font-main);
        color: #fff;
        cursor: pointer;
        transition: var(--transition-smooth);
        box-sizing: border-box;
    }

    .preset-picker-trigger:hover,
    .preset-picker-trigger:focus {
        outline: none;
        border-color: var(--accent-violet);
        background: rgba(255, 255, 255, 0.12);
        box-shadow: 0 0 0 3px rgba(168, 85, 247, 0.2), 0 0 20px rgba(168, 85, 247, 0.08);
    }

    .preset-picker-trigger:disabled {
        opacity: .45;
        cursor: not-allowed;
        box-shadow: none;
    }

    .preset-picker-trigger.is-placeholder .preset-picker-trigger-text {
        color: var(--text-placeholder);
    }

    .preset-picker-trigger-text {
        flex: 1;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        text-align: left;
    }

    .preset-picker-trigger i {
        flex: 0 0 auto;
        color: var(--accent-violet);
        transition: transform .2s ease;
    }

    .preset-picker.is-open .preset-picker-trigger i {
        transform: rotate(180deg);
    }

    .preset-picker-menu {
        position: absolute;
        top: calc(100% + .65rem);
        left: 0;
        right: 0;
        padding: .5rem;
        max-height: min(320px, 42vh);
        overflow-y: auto;
        background: rgba(22, 18, 46, 0.96);
        border: 1px solid rgba(168, 85, 247, 0.2);
        border-radius: 14px;
        box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
        opacity: 0;
        pointer-events: none;
        transform: translateY(-6px);
        transition: opacity .18s ease, transform .18s ease;
        z-index: 12020 !important;
    }

    .preset-picker.is-open .preset-picker-menu {
        opacity: 1;
        pointer-events: auto;
        transform: translateY(0);
    }

    .preset-picker.open-upward .preset-picker-menu {
        top: auto;
        bottom: calc(100% + .65rem);
        transform: translateY(6px);
    }

    .preset-picker.open-upward.is-open .preset-picker-menu {
        transform: translateY(0);
    }

    .preset-picker-search-wrap {
        position: sticky;
        top: -0.5rem;
        margin: -0.5rem -0.5rem .45rem -0.5rem;
        padding: .5rem;
        background: rgba(22, 18, 46, 0.98);
        border-bottom: 1px solid rgba(168, 85, 247, 0.2);
        z-index: 2;
        border-top-left-radius: 14px;
        border-top-right-radius: 14px;
    }

    .preset-picker-search-inner {
        display: flex;
        align-items: center;
        gap: .5rem;
        padding: .4rem .65rem;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(168, 85, 247, 0.22);
        border-radius: 8px;
    }

    .preset-picker-search-inner:focus-within {
        border-color: var(--accent-violet);
        background: rgba(255, 255, 255, 0.12);
        box-shadow: 0 0 0 2px rgba(168, 85, 247, 0.2);
    }

    .preset-picker-search-inner i {
        color: var(--accent-violet);
        font-size: .8rem;
    }

    .preset-picker-search-input {
        width: 100%;
        background: transparent;
        border: none;
        outline: none;
        color: #fff;
        font-size: .88rem;
        font-family: var(--font-main);
    }

    .preset-picker-search-input::placeholder {
        color: var(--text-placeholder);
    }

    .preset-picker-no-results {
        padding: .75rem .8rem;
        font-size: .85rem;
        color: var(--text-placeholder);
        text-align: center;
    }

    .preset-picker-group+.preset-picker-group {
        margin-top: .45rem;
        padding-top: .45rem;
        border-top: 1px solid rgba(255, 255, 255, 0.08);
    }

    .preset-picker-group-label {
        padding: .35rem .65rem .5rem;
        font-size: .72rem;
        font-weight: 700;
        letter-spacing: .05em;
        text-transform: uppercase;
        color: #c084fc;
    }

    .preset-picker-option {
        width: 100%;
        display: block;
        text-align: left;
        background: transparent;
        border: 1px solid transparent;
        border-radius: 10px;
        padding: .72rem .8rem;
        color: #fff;
        font-size: .9rem;
        font-family: var(--font-main);
        cursor: pointer;
        transition: var(--transition-smooth);
    }

    .preset-picker-option:hover,
    .preset-picker-option:focus {
        outline: none;
        background: rgba(168, 85, 247, 0.14);
        border-color: rgba(168, 85, 247, 0.28);
    }

    .preset-picker-option.is-selected {
        background: rgba(168, 85, 247, 0.18);
        border-color: rgba(168, 85, 247, 0.34);
        color: #fff;
    }

    .preset-picker-option.is-clear-option {
        margin-bottom: .35rem;
    }

    .field-group {
        position: relative;
    }

    .field-hint {
        font-size: .75rem;
        color: var(--text-secondary);
        margin-top: .3rem;
    }

    /* Subsections */
    .subsection {
        margin-bottom: 1rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid var(--border);
    }

    .subsection:last-child {
        margin-bottom: 0;
        padding-bottom: 0;
        border-bottom: none;
    }

    .subsection-label {
        font-size: .8rem;
        font-weight: 600;
        color: var(--text-secondary);
        margin-bottom: .75rem;
        display: block;
    }

    .subsection-label-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: .75rem;
        margin-top: .5rem;
    }

    .location-row {
        display: flex;
        gap: 0.5rem;
        align-items: center;
        margin-bottom: 0.5rem;
        animation: fadeSlideIn 0.3s ease-out;
    }

    .location-row .location-province-control {
        flex: 0 0 240px;
        min-width: 0;
        position: relative;
    }

    .location-row .location-localities {
        flex: 1;
        min-width: 0;
    }

    .location-row .location-localities-wrap {
        flex: 1;
        min-width: 0;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.4rem;
    }

    .location-whole-province-toggle {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        width: fit-content;
        padding: 0.3rem 0.6rem;
        margin: 0;
        cursor: pointer;
        background: rgba(255, 255, 255, 0.03);
        border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.1));
        border-radius: 8px;
        transition: var(--transition-smooth);
        user-select: none;
    }

    .location-whole-province-toggle input {
        display: none;
    }

    .location-whole-province-toggle .checkbox-box {
        width: 16px;
        height: 16px;
        margin: 0;
    }

    .location-whole-province-toggle .checkbox-text {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--text-muted, #6c757d);
    }

    .location-whole-province-toggle input:checked+.checkbox-box {
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        border-color: var(--accent-violet);
        color: white;
    }

    .location-whole-province-toggle.is-checked {
        background: rgba(168, 85, 247, 0.1);
        border-color: var(--accent-violet, #a855f7);
    }

    .location-whole-province-toggle.is-disabled {
        opacity: 0.55;
        cursor: not-allowed !important;
        pointer-events: auto;
    }

    .location-whole-province-toggle.is-disabled * {
        cursor: not-allowed !important;
    }

    .location-whole-province-toggle.is-disabled:hover {
        border-color: var(--glass-border) !important;
        background: rgba(255, 255, 255, 0.03) !important;
    }

    .regions-grid .checkbox-item.region-locked {
        cursor: not-allowed !important;
        pointer-events: auto !important;
    }

    .regions-grid .checkbox-item.region-locked * {
        cursor: not-allowed !important;
    }

    .regions-grid .checkbox-item.region-locked:hover {
        background: rgba(255, 255, 255, 0.05) !important;
        border-color: var(--glass-border) !important;
    }

    .regions-grid .checkbox-item.region-locked-disabled {
        opacity: 0.35 !important;
        cursor: not-allowed !important;
        pointer-events: auto !important;
    }

    .regions-grid .checkbox-item.region-locked-disabled * {
        cursor: not-allowed !important;
    }

    .regions-grid .checkbox-item.region-locked-disabled:hover {
        background: rgba(255, 255, 255, 0.05) !important;
        border-color: var(--glass-border) !important;
    }

    .location-localities:disabled {
        opacity: 0.45 !important;
        cursor: not-allowed !important;
        background: rgba(255, 255, 255, 0.03) !important;
    }

    .btn-add-location {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        border: 1px dashed rgba(168, 85, 247, 0.4);
        background: rgba(168, 85, 247, 0.08);
        color: var(--accent-violet);
        font-size: 0.85rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        line-height: 1;
        transition: all 0.3s ease;
        flex-shrink: 0;
    }

    .btn-add-location:hover {
        background: rgba(168, 85, 247, 0.2);
        border-color: var(--accent-violet);
        transform: scale(1.1);
    }

    .btn-remove-location {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        border: none;
        background: rgba(255, 61, 113, 0.12);
        color: var(--error);
        font-size: 0.7rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        line-height: 1;
        transition: all 0.3s ease;
        flex-shrink: 0;
    }

    .btn-remove-location:hover {
        background: rgba(255, 61, 113, 0.25);
        transform: scale(1.1);
    }

    .location-preview {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        align-items: center;
        gap: 0.55rem;
        text-align: center;
        font-size: 0.8rem;
        color: var(--text-muted);
        padding: 0.65rem 0.8rem;
        background: rgba(255, 255, 255, 0.03);
        border: 1px solid rgba(255, 255, 255, 0.06);
        border-radius: 10px;
        margin-top: 0.5rem;
        min-height: 1.8rem;
        transition: all 0.3s ease;
        word-break: break-word;
    }

    .location-preview:empty {
        display: none;
    }

    .location-preview.has-content {
        color: var(--text-secondary);
        border-color: rgba(168, 85, 247, 0.15);
        background: rgba(168, 85, 247, 0.04);
    }

    .location-preview-chip {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        max-width: 100%;
        padding: 0.45rem 0.8rem;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.06);
        border: 1px solid rgba(168, 85, 247, 0.16);
        color: #fff;
        font-size: 0.78rem;
        font-style: normal;
        line-height: 1.35;
        text-align: center;
        box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.02);
    }

    @media (max-width: 768px) {
        .location-row {
            flex-wrap: wrap;
        }

        .location-row .location-province-control {
            flex: 1 1 100%;
        }

        .location-row .location-localities-wrap {
            flex: 1 1 100%;
            grid-template-columns: 1fr;
            align-items: stretch;
        }

        .location-preview {
            justify-content: center;
        }

        .location-preview-chip {
            width: 100%;
        }
    }

    /* Checkboxes */
    .checkbox-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
        gap: .75rem;
    }

    .checkbox-grid.regions-grid {
        grid-template-columns: repeat(4, minmax(160px, 210px));
        gap: .8rem;
        justify-content: center;
    }

    .regions-grid .checkbox-item {
        min-height: 52px;
        min-width: 0;
        width: 100%;
        box-sizing: border-box;
        justify-content: center;
        text-align: center;
        padding: .75rem 1rem;
        gap: .55rem;
    }

    .regions-grid .region-label-content {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .35rem;
        flex: 0 1 auto;
        min-width: 0;
        max-width: 100%;
        margin-top: .2rem;
    }

    .regions-grid .checkbox-text {
        flex: 0 1 auto;
        min-width: 0;
        display: inline-block;
        text-align: center;
        line-height: 1.25;
        font-weight: 600;
    }

    .regions-grid .region-hint-icon {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 17px;
        height: 17px;
        margin-left: 0;
        color: rgba(255, 255, 255, 0.62);
        font-size: .72rem;
        line-height: 1;
        transform: none;
        flex: 0 0 auto;
    }

    .regions-grid .region-hint-icon i {
        display: block;
        line-height: 1;
    }

    .regions-grid .checkbox-box {
        flex-shrink: 0;
    }

    .region-country-item {
        grid-column: 2 / span 2;
        justify-self: center;
        width: min(70%, 160px);
    }

    .region-hint-icon {
        position: relative;
        margin-left: auto;
        color: var(--text-muted);
        font-size: .7rem;
        cursor: help;
        flex-shrink: 0;
    }

    .region-hint-icon:hover {
        color: var(--accent-violet);
    }

    .region-hint-tooltip {
        display: none;
        position: absolute;
        bottom: calc(100% + 8px);
        left: 50%;
        transform: translateX(-50%);
        background: rgba(30, 20, 50, 0.95);
        border: 1px solid var(--accent-violet);
        color: var(--text-primary);
        padding: .5rem .75rem;
        border-radius: 10px;
        font-size: .75rem;
        font-weight: 400;
        line-height: 1.4;
        white-space: normal;
        width: 240px;
        z-index: 100;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.5);
        pointer-events: none;
    }

    .region-hint-icon:hover .region-hint-tooltip {
        display: block;
    }

    @media (max-width: 1100px) {
        .checkbox-grid.regions-grid {
            grid-template-columns: repeat(3, minmax(160px, 210px));
        }

        .region-country-item {
            grid-column: 1 / -1;
        }
    }

    @if(isset($isModal) && $isModal && $modo === 'editar')
        .checkbox-grid.regions-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            justify-content: center;
            max-width: 676px;
            margin: 0 auto;
            gap: .7rem;
        }

        .regions-grid .checkbox-item {
            width: 100%;
            max-width: none;
        }

        .region-country-item {
            grid-column: 2 / span 2;
            justify-self: center;
            width: min(100%, 170px);
            max-width: 170px;
        }

        @media (max-width: 760px) {
            .checkbox-grid.regions-grid {
                grid-template-columns: repeat(2, minmax(140px, 160px));
                max-width: 332px;
            }

            .region-country-item {
                grid-column: 1 / -1;
                width: min(100%, 170px);
            }
        }

        @media (max-width: 420px) {
            .checkbox-grid.regions-grid {
                grid-template-columns: 1fr;
                max-width: 160px;
            }

            .regions-grid .checkbox-item,
            .region-country-item {
                width: 100%;
                max-width: 100%;
            }

            .region-country-item {
                grid-column: auto;
            }
        }

    @endif .checkbox-simple-row {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        align-items: center;
    }

    .checkbox-simple-row .checkbox-item {
        padding: .4rem .75rem;
        min-width: auto;
    }

    .checkbox-item {
        display: flex;
        align-items: center;
        gap: .5rem;
        padding: .65rem .9rem;
        background: rgba(255, 255, 255, 0.05);
        border: 1px solid var(--glass-border);
        border-radius: 10px;
        cursor: pointer;
        transition: var(--transition-smooth);
    }

    .checkbox-item:hover {
        background: rgba(168, 85, 247, 0.1);
        border-color: var(--accent-violet);
    }

    .checkbox-item input {
        display: none;
    }

    .checkbox-box {
        width: 18px;
        height: 18px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: transparent;
        border: 2px solid var(--text-muted);
        border-radius: 5px;
        color: transparent;
        transition: var(--transition-smooth);
        font-size: .6rem;
    }

    .checkbox-item input:checked+.checkbox-box {
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        border-color: var(--accent-violet);
        color: white;
    }

    .checkbox-text {
        font-size: .85rem;
        color: var(--text-secondary);
        font-weight: 500;
    }

    .compact-check {
        padding: .4rem .75rem;
        min-width: auto;
    }

    /* Radio pills */
    .radio-group {
        display: flex;
        gap: .5rem;
        flex-wrap: wrap;
        margin-top: .2rem;
        align-items: center;
    }

    .radio-pill {
        display: inline-flex;
        align-items: center;
        gap: .5rem;
        padding: .5rem 1rem;
        background: rgba(255, 255, 255, 0.05);
        border: 1px solid var(--glass-border);
        border-radius: 20px;
        cursor: pointer;
        font-size: .85rem;
        font-weight: 600;
        color: var(--text-secondary);
        transition: var(--transition-smooth);
    }

    .net-element-pill {
        justify-content: center;
        min-width: 74px;
        padding: .45rem .75rem;
        text-align: center;
    }

    .net-element-pill span {
        min-width: 2.35rem;
        text-align: center;
        line-height: 1;
        font-weight: 700;
    }

    .radio-pill input {
        accent-color: var(--accent-violet);
    }

    .radio-pill:has(input:checked) {
        background: rgba(168, 85, 247, 0.15);
        border-color: var(--accent-violet);
        color: #fff;
    }

    .net-element-pill input[type="checkbox"] {
        display: none;
    }

    .net-element-pill input[type="checkbox"]:checked+.checkbox-box {
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        border-color: var(--accent-violet);
        color: white;
    }

    .field-exception {
        font-size: 0.72rem;
        font-weight: 400;
        font-style: italic;
        color: var(--text-muted);
        margin-left: 0;
    }

    /* Estimate row */
    .estimate-row {
        display: flex;
        align-items: flex-end;
        gap: .85rem;
        flex-wrap: wrap;
    }

    .estimate-field {
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
        min-width: 75px;
    }

    .estimate-select {
        padding: .6rem .75rem !important;
        font-size: .9rem !important;
        height: 42px;
    }

    .estimate-select-wrap {
        width: 100%;
    }

    .estimate-select-wrap .preset-picker-trigger {
        min-height: 42px;
        padding: .6rem .75rem;
    }

    .estimate-divider {
        width: 1px;
        align-self: flex-end;
        height: 32px;
        background: var(--glass-border);
        margin: 0 .25rem 5px;
    }

    #noEstimateWrap {
        min-height: 42px;
        margin-bottom: 0;
        box-sizing: border-box;
        align-self: flex-end;
        display: inline-flex;
    }

    #noEstimateWrap .checkbox-text {
        font-weight: 500;
    }

    .modo-crear #noEstimateWrap .checkbox-text {
        display: inline-flex;
        align-items: center;
        line-height: 1;
        transform: translateY(1px);
    }

    /* Datetime Split */
    .datetime-split {
        display: flex;
        gap: 0.5rem;
        align-items: center;
    }

    .split-date {
        flex: 2;
    }

    .split-time-picker {
        flex: 1;
        min-width: 96px;
        position: relative;
    }

    .split-time-picker .preset-picker-trigger {
        min-height: 48px;
    }

    .datetime-split .field-input::-webkit-calendar-picker-indicator {
        filter: brightness(0) invert(1);
        opacity: 1;
        cursor: pointer;
    }

    /* Speech presets */
    .speech-presets {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        margin-bottom: .75rem;
    }

    .speech-btn {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        padding: .45rem .85rem;
        border-radius: 20px;
        font-size: .78rem;
        font-weight: 500;
        background: rgba(255, 255, 255, 0.05);
        border: 1px solid var(--glass-border);
        color: var(--text-secondary);
        cursor: pointer;
        transition: var(--transition-smooth);
        font-family: var(--font-main);
    }

    .speech-btn:hover {
        background: rgba(168, 85, 247, 0.15);
        border-color: rgba(168, 85, 247, 0.4);
        color: #c084fc;
        transform: translateY(-2px);
    }

    .speech-btn i {
        font-size: .75rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.2em;
        line-height: 1;
        margin-top: -1px;
        vertical-align: middle;
    }

    .speech-btn.active {
        background: rgba(168, 85, 247, 0.2);
        border-color: var(--accent-violet);
        color: #c084fc;
    }

    /* Preset value badge (auto-filled net element) */
    .net-element-preset-display {
        margin-top: .4rem;
        display: flex;
        justify-content: center;
        width: 100%;
    }

    .preset-value-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .4rem;
        padding: .55rem 1.1rem;
        background: linear-gradient(135deg, rgba(168, 85, 247, 0.15), rgba(59, 130, 246, 0.15));
        border: 1px solid rgba(168, 85, 247, 0.35);
        border-radius: 20px;
        color: #fff;
        font-size: .9rem;
        font-weight: 600;
        letter-spacing: .01em;
        box-shadow: 0 2px 10px rgba(168, 85, 247, 0.15);
    }

    .preset-value-badge i {
        font-size: .9rem;
        opacity: .95;
        color: inherit;
    }

    .preset-dependent {
        transition: opacity 0.4s ease, transform 0.4s ease;
    }

    .field-grid.one-col {
        grid-template-columns: 1fr;
    }

    .preset-falla-multi {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: .65rem;
        margin-top: .2rem;
    }

    .preset-falla-multi .checkbox-item {
        min-height: 48px;
        justify-content: center;
        align-items: center;
        text-align: center;
    }

    .preset-falla-multi .checkbox-text {
        line-height: 1.3;
        text-align: center;
        font-weight: 500;
    }

    .plataformas-edit-group {
        margin-bottom: 1.25rem;
    }

    .plataformas-edit-shell {
        padding: 1rem;
        background: rgba(255, 255, 255, 0.04);
        border: 1px solid rgba(168, 85, 247, 0.18);
        border-radius: 14px;
        box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.02);
    }

    .plataformas-edit-shell .preset-falla-multi {
        margin-top: 0;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: .8rem;
        justify-content: center;
        max-width: 920px;
        margin-left: auto;
        margin-right: auto;
    }

    .plataformas-edit-shell .checkbox-item {
        min-height: 52px;
        min-width: 0;
        width: 100%;
        box-sizing: border-box;
        justify-content: center;
        text-align: center;
        padding: .75rem 1rem;
        gap: .55rem;
        background: rgba(255, 255, 255, 0.05);
    }

    .plataformas-edit-shell .checkbox-box {
        flex-shrink: 0;
    }

    .plataformas-edit-shell .checkbox-text {
        flex: 0 1 auto;
        min-width: 0;
        display: inline-block;
        text-align: center;
        line-height: 1.25;
        font-weight: 500;
    }

    .plataformas-edit-shell .field-hint {
        margin-top: .75rem;
        text-align: center;
    }

    @media (max-width: 980px) {
        .plataformas-edit-shell .preset-falla-multi {
            grid-template-columns: repeat(3, minmax(160px, 210px));
            max-width: 676px;
        }
    }

    @media (max-width: 760px) {
        .plataformas-edit-shell .preset-falla-multi {
            grid-template-columns: repeat(2, minmax(140px, 160px));
            max-width: 332px;
            margin-left: auto;
            margin-right: auto;
        }
    }

    @media (max-width: 420px) {
        .plataformas-edit-shell .preset-falla-multi {
            grid-template-columns: 1fr;
            max-width: 160px;
        }

        .plataformas-edit-shell .checkbox-item {
            width: 100%;
            max-width: 100%;
        }
    }

    /* Actions */
    .form-actions {
        display: flex;
        justify-content: flex-end;
        gap: 1rem;
        margin-top: 2.5rem;
        padding-top: 1.5rem;
        border-top: 1px solid var(--glass-border);
    }

    @keyframes fa-spin {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(359deg);
        }
    }

    .fa-spin {
        animation: fa-spin 2s infinite linear !important;
    }

    .btn-primary,
    .btn-secondary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .6rem;
        padding: .9rem 1.75rem;
        font-size: .95rem;
        font-weight: 600;
        font-family: var(--font-main);
        border-radius: 12px;
        cursor: pointer;
        transition: var(--transition-smooth);
        text-decoration: none;
        border: none;
    }

    .btn-primary {
        background: linear-gradient(135deg, var(--accent-primary), var(--accent-violet));
        color: white;
        box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);
        position: relative;
        overflow: hidden;
    }

    .btn-primary::after {
        content: '';
        position: absolute;
        top: -50%;
        left: -50%;
        width: 200%;
        height: 200%;
        background: linear-gradient(45deg, transparent 40%, rgba(255, 255, 255, 0.12) 50%, transparent 60%);
        animation: btnShimmer 3s ease-in-out infinite;
    }

    @keyframes btnShimmer {
        0% {
            transform: translateX(-100%) rotate(25deg)
        }

        100% {
            transform: translateX(100%) rotate(25deg)
        }
    }

    .btn-primary:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 25px rgba(168, 85, 247, 0.5);
        color: #fff;
    }

    .btn-primary.btn-close-message {
        background: linear-gradient(135deg, #00d68f 0%, #00b87c 55%, #009f6b 100%);
        box-shadow: 0 6px 18px rgba(0, 184, 124, 0.38);
    }

    .btn-primary.btn-close-message:hover {
        box-shadow: 0 10px 28px rgba(0, 184, 124, 0.5);
    }

    .btn-secondary {
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid var(--glass-border);
        color: var(--text-secondary);
    }

    .btn-secondary:hover {
        background: rgba(255, 255, 255, 0.15);
        color: #fff;
        transform: translateY(-2px);
    }

    @media (max-width: 768px) {
        .wo-create-container {
            padding: 1rem;
        }

        .create-header {
            padding: 1rem 1.25rem;
            border-radius: 16px;
            flex-direction: column;
            align-items: flex-start;
            gap: 1rem;
        }

        .header-title h1 {
            font-size: 1.35rem;
        }

        .field-grid.two-cols,
        .field-grid.three-cols {
            grid-template-columns: 1fr;
        }

        .estimate-row {
            flex-direction: column;
            align-items: stretch;
        }

        .estimate-divider {
            display: none;
        }

        #noEstimateWrap {
            width: 100%;
            justify-content: center;
        }

        .form-actions {
            flex-direction: column;
            justify-content: center;
        }

        .btn-primary,
        .btn-secondary {
            width: 100%;
        }
    }

    #netElementPills .net-element-pill {
        flex: 0 0 auto;
    }

    #netElementFieldLabel {
        align-items: center;
        line-height: 1;
        margin-bottom: 6px;
        min-height: 1.75rem;
    }

    .product-service-header-row {
        flex-wrap: nowrap;
        min-height: 1.75rem;
        min-width: 0;
    }

    .product-service-header-row .field-label {
        flex: 1 1 auto;
        min-width: 0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .product-service-header-row #tuentiContainer,
    .product-service-header-row #lblTuentiProduct,
    .product-service-header-row .mit-services-checks-container {
        flex: 0 0 auto;
        white-space: nowrap;
    }

    .service-checkbox-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.32rem;
        padding: 0.24rem 0.55rem;
        margin: 0;
        cursor: pointer;
        border-radius: 7px;
        border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.1));
        background: rgba(255, 255, 255, 0.03);
        transition: var(--transition-smooth);
        user-select: none;
    }

    .service-checkbox-pill:hover {
        background: rgba(255, 255, 255, 0.07);
    }

    .service-checkbox-pill .checkbox-box {
        width: 14px;
        height: 14px;
        min-width: 14px;
        margin: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 4px;
        border: 1px solid var(--text-muted, #6c757d);
        background: transparent;
        color: transparent;
        transition: var(--transition-smooth);
    }

    .service-checkbox-pill .checkbox-box i {
        font-size: 0.52rem;
    }

    .service-checkbox-pill .checkbox-text {
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--text-muted, #6c757d);
        transition: var(--transition-smooth);
    }

    .service-checkbox-pill.is-checked {
        background: rgba(168, 85, 247, 0.1);
        border-color: var(--accent-violet, #a855f7);
    }

    .service-checkbox-pill.is-checked .checkbox-box {
        background: var(--accent-violet, #a855f7);
        border-color: var(--accent-violet, #a855f7);
        color: #fff;
    }

    .service-checkbox-pill.is-checked .checkbox-text {
        color: var(--accent-violet, #a855f7);
    }

    #netElementPresetValue {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        min-height: 2.8rem;
    }

    #netElementPresetDisplay {
        display: flex;
        align-items: center;
        min-height: 3rem;
    }

    #netElementPresetDisplay.is-platforms-preset {
        align-items: center;
    }

    #netElementPresetDisplay.is-platforms-preset #netElementPresetValue {
        width: auto;
        min-height: 3rem;
        padding: .4rem .9rem;
        align-items: center;
        border-radius: 20px;
        box-sizing: border-box;
        line-height: 1.1;
    }

    #productRichEditor {
        display: block;
        max-height: none;
        min-height: 3rem;
        overflow-y: hidden;
        padding-top: .8rem;
        padding-bottom: .8rem;
        line-height: 1.2;
    }

    #productCustom {
        display: block;
        min-height: 3rem !important;
        padding-top: .8rem;
        padding-bottom: .8rem;
        line-height: 1.2;
    }

    #netElementManualInput {
        min-height: 3rem;
        padding-top: .8rem;
        padding-bottom: .8rem;
        line-height: 1.2;
    }

    /* Igualar alto visual sin cortar la parte superior */
    #productRichEditor,
    #productCustom {
        min-height: 3rem;
        padding-top: .8rem;
        padding-bottom: .8rem;
        line-height: 1.2;
        box-sizing: border-box;
    }

    #netElementPills {
        display: flex;
        flex-wrap: nowrap;
        justify-content: flex-start;
        align-items: center;

        min-height: 3rem;
        height: auto;
        margin-top: 0;

        padding-top: 0;
        padding-bottom: 0;

        overflow-x: auto;
        overflow-y: visible;

        -webkit-overflow-scrolling: touch;
        scrollbar-width: thin;
        box-sizing: border-box;
    }

    #netElementPills .net-element-pill {
        flex: 0 0 auto;
        min-height: 3rem;
        height: 3rem;

        padding: .5rem 1rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;

        box-sizing: border-box;
    }

    /* En edición, igualar ambas columnas del grid de net element / producto */
    .modo-editar .field-grid.two-cols {
        align-items: stretch;
    }

    .modo-editar .field-grid.two-cols>.field-group {
        display: flex;
        flex-direction: column;
    }

    .modo-editar #netElementPresetDisplay {
        min-height: 0;
        margin-top: 0;
        flex: 1;
        align-items: center;
    }

    .modo-editar #netElementPresetValue {
        min-height: 2.1rem;
        padding: .4rem .9rem;
    }

    .modo-editar #netElementPills {
        min-height: 0;
        flex: 1;
        align-items: center;
    }

    .modo-editar #productRichShell {
        flex: 1;
    }

    /* Texto del campo producto centrado verticalmente en editar/cierre */
    .modo-editar #productRichEditor {
        display: block;
        align-items: initial;
        padding-top: .8rem;
        padding-bottom: .8rem;
        line-height: 1.25;
    }

    #productRichEditor.is-empty {
        display: flex;
        align-items: center;
        justify-content: flex-start;
        text-align: left;
    }

    #productRichEditor.mit-product-editor {
        text-align: center;
    }

    #productRichEditor.mit-product-editor.is-empty {
        justify-content: center;
        text-align: center;
    }

    /* Fondo violeta estable: conserva el look glass sin blur pesado al scrollear. */
    .form-section,
    .glass-card {
        background: #4A417C !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
        transition: border-color 0.4s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.4s cubic-bezier(0.4, 0, 0.2, 1) !important;
    }

    .create-header,
    .show-create-header {
        background: linear-gradient(135deg, #3A3361 0%, #4A417C 100%) !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
        transition: border-color 0.4s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.4s cubic-bezier(0.4, 0, 0.2, 1) !important;
    }

    .form-section>.section-header {
        background: #3A3361 !important;
    }

    .light-theme .form-section,
    .light-theme .glass-card,
    .light-theme .create-header,
    .light-theme .show-create-header {
        background: #dee0e0 !important;
    }

    .form-section:hover:not(.is-picker-open),
    .glass-card:hover,
    .create-header:hover,
    .show-create-header:hover {
        border-color: rgba(255, 255, 255, 0.32) !important;
        box-shadow: var(--glass-shadow), 0 0 0 1px rgba(255, 255, 255, 0.10), 0 0 28px rgba(255, 255, 255, 0.08) !important;
        transform: none !important;
    }

    /* Toolbar de Grupo, Servicios y Clientes */
    .group-radio-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.3rem 0.75rem;
        border-radius: 8px;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        background: rgba(255, 255, 255, 0.04);
        border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.12));
        color: var(--text-muted, #94a3b8);
        transition: all 0.2s ease;
        user-select: none;
    }

    .group-radio-pill:hover {
        background: rgba(255, 255, 255, 0.08);
        color: #fff;
    }

    .group-radio-pill.active {
        background: rgba(168, 85, 247, 0.18);
        border-color: var(--accent-violet, #a855f7);
        color: #fff;
        box-shadow: 0 0 10px rgba(168, 85, 247, 0.25);
    }

    .group-radio-pill.active i {
        color: var(--accent-violet, #a855f7);
    }

    .toggle-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.22rem 0.6rem;
        border-radius: 6px;
        font-size: 0.72rem;
        font-weight: 600;
        cursor: pointer;
        background: rgba(255, 255, 255, 0.04);
        border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.1));
        color: var(--text-muted, #94a3b8);
        transition: all 0.2s ease;
        user-select: none;
    }

    .toggle-pill .pill-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.2);
        transition: background 0.2s ease;
    }

    .toggle-pill:hover {
        background: rgba(255, 255, 255, 0.08);
        color: #fff;
    }

    .toggle-pill.active {
        background: rgba(56, 189, 248, 0.12);
        border-color: rgba(56, 189, 248, 0.45);
        color: #fff;
    }

    .toggle-pill.active .pill-dot {
        background: #38bdf8;
        box-shadow: 0 0 6px #38bdf8;
    }

    .toggle-pill.client-pill.active {
        background: rgba(52, 211, 153, 0.12);
        border-color: rgba(52, 211, 153, 0.45);
    }

    .toggle-pill.client-pill.active .pill-dot {
        background: #34d399;
        box-shadow: 0 0 6px #34d399;
    }

    /* Sitios de Performance */
    .site-autocomplete-dropdown {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        z-index: 1050;
        margin-top: 4px;
        max-height: 220px;
        overflow-y: auto;
        background: #2b254a;
        border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.16));
        border-radius: 8px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.4);
    }

    .site-dropdown-item {
        padding: 0.5rem 0.8rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        transition: background 0.15s ease;
    }

    .site-dropdown-item:last-child {
        border-bottom: none;
    }

    .site-dropdown-item:hover,
    .site-dropdown-item.selected {
        background: rgba(168, 85, 247, 0.18);
    }

    .performance-site-card {
        background: rgba(255, 255, 255, 0.03);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 8px;
        padding: 0.6rem 0.8rem;
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
    }

    .performance-site-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    .site-ext-link {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        font-size: 0.72rem;
        padding: 0.22rem 0.55rem;
        border-radius: 5px;
        background: rgba(255, 255, 255, 0.06);
        border: 1px solid rgba(255, 255, 255, 0.12);
        color: #38bdf8 !important;
        text-decoration: none !important;
        transition: all 0.2s ease;
    }

    .site-ext-link:hover {
        background: rgba(56, 189, 248, 0.15);
        border-color: #38bdf8;
        transform: translateY(-1px);
    }
</style>
@stop
@section('js')
<script>
    const SPEECHES = {
        determinar: 'Sr./Sra. Le confirmo que hemos detectado un incidente en la zona en la que Ud. se encuentra en este momento. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.',
        transmision: 'Sr./Sra. Le confirmo que hemos detectado un incidente en la zona en la que Ud. se encuentra en este momento. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.',
        climatico: 'Sr/Sra le informamos que, producto de factores climáticos, se detectan problemas con la antena que brinda cobertura en su zona. Nuestro equipo especializado se encuentra trabajando para resolverlo y es posible que hasta que encontremos la solución definitiva, tenga señal intermitente. Le pedimos disculpas por las molestias ocasionadas.',
        energia: 'Sr/Sra le informamos que, producto de un corte de energía eléctrica, se detectan problemas con la antena que brinda cobertura en su zona. Nuestro equipo especializado se encuentra trabajando para resolverlo y es posible que hasta que encontremos la solución definitiva, tenga señal intermitente. Le pedimos disculpas por las molestias ocasionadas.',
        fo: 'Sr/Sra le informamos que se ha verificado un corte de fibra óptica, provocado por maquinarias de otras empresas que se encuentran realizando obras en la zona, el cual afecta la antena que le brinda cobertura. Nuestro equipo especializado se encuentra trabajando para resolverlo y es posible que hasta que encontremos la solución definitiva, tenga señal intermitente. Le pedimos disculpas por las molestias ocasionadas.',
        core: 'Sr./Sra. Le confirmo que hemos detectado un incidente en una de nuestras plataformas que brindan servicio a su teléfono móvil. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.',
    };
    const NOC_INCIDENT_OPTIONS = @json($nocIncidentOptions ?? []);
    const WO_PREFILL = @json($woPrefill ?? []);
    const EVENT_PRESETS = {
        swap: {
            label: 'AUTOMÁTICAS — Swap',
            type: 'automation',
            netElement: null,
            fallas: []
        },
        libre: {
            label: 'Evento libre',
            type: 'custom',
            netElement: null,
            fallas: []
        },
        rbs: {
            label: 'Telefonía Móvil — Caída de RBs / Servicio móvil',
            type: 'rbs',
            netElement: null,
            fallas: [
                { falla: 'Causa a determinar', sintoma: 'Se verifican inconvenientes en telefonía móvil para tráfico de voz, datos y SMS', causa: 'A determinar', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en la zona en la que Ud. se encuentra en este momento. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Corte de fibra óptica / transmisión', sintoma: 'Se verifican inconvenientes en telefonía móvil por corte de fibra óptica / transmisión', causa: 'Corte de fibra óptica / Transmisión', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en la zona en la que Ud. se encuentra en este momento. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Factores climáticos', sintoma: 'Se verifican inconvenientes en telefonía móvil por factores climáticos', causa: 'Factores climáticos', speech: 'Sr/Sra le informamos que, producto de factores climáticos, se detectan problemas con la antena que brinda cobertura en su zona. Nuestro equipo especializado se encuentra trabajando para resolverlo y es posible que hasta que encontremos la solución definitiva, tenga señal intermitente. Le pedimos disculpas por las molestias ocasionadas.' },
                { falla: 'Corte de energía en zona', sintoma: 'Se verifican inconvenientes en telefonía móvil por corte de energía en zona', causa: 'Corte de energía en zona', speech: 'Sr/Sra le informamos que, producto de un corte de energía eléctrica, se detectan problemas con la antena que brinda cobertura en su zona. Nuestro equipo especializado se encuentra trabajando para resolverlo y es posible que hasta que encontremos la solución definitiva, tenga señal intermitente. Le pedimos disculpas por las molestias ocasionadas.' },
                { falla: 'Proveniente de NOC / CORE', sintoma: 'Se verifican inconvenientes en telefonía móvil proveniente de plataformas NOC/CORE', causa: 'Plataformas', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en una de nuestras plataformas que brindan servicio a su teléfono móvil. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Problemas de performance de Red', producto: '(VOZ - DATOS - SMS - MMS - VoLTE - M2M)', sintoma: 'Se verifican problemas de degradación y performance de red en sitios móviles', causa: 'Performance de red', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en la zona en la que Ud. se encuentra en este momento. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
            ]
        },
        roaming: {
            label: 'Roaming — Problemas con servicios de Roaming internacional',
            type: 'roaming',
            netElement: 'Roaming internacional',
            fallas: [
                {
                    falla: 'Fallas en destino internacional',
                    producto: 'Roaming internacional (VOZ - DATOS - SMS - MMS - VoLTE - M2M)',
                    sintoma: 'Se verifican inconvenientes en los servicios de Roaming internacional para usuarios en destino',
                    causa: 'Roaming internacional',
                    speech: 'Sr./Sra. Le confirmo que registramos inconvenientes en el servicio de Roaming internacional en el destino indicado. Nuestro equipo especializado se encuentra gestionando el restablecimiento del servicio con los operadores correspondientes. Le pedimos disculpas por las molestias ocasionadas.',
                    place: '',
                    regions: [45]
                }
            ]
        },
        telefonia_fija: {
            label: 'Telefonía Fija — VoIP',
            type: 'telefonia_fija',
            netElement: 'VoIP',
            fallas: [
                { falla: 'Causa a determinar', producto: 'Telefonía fija / Voz (VoIP)', sintoma: 'Se verifican inconvenientes en el servicio de telefonía fija sobre la plataforma VoIP', causa: 'A determinar', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente que afecta el servicio de telefonía fija. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Señalización fija', producto: 'Telefonía fija / Voz (VoIP)', sintoma: 'Se verifican inconvenientes en el servicio de telefonía fija por fallas de señalización VoIP', causa: 'Señalización fija', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente que afecta la señalización del servicio de telefonía fija. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Corte de fibra óptica / transmisión', producto: 'Telefonía fija / Voz (VoIP)', sintoma: 'Se verifican inconvenientes en el servicio de telefonía fija por corte de fibra óptica / transmisión', causa: 'Corte de fibra óptica / Transmisión', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente que afecta el servicio de telefonía fija por un inconveniente de transmisión. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Corte de energía en zona', producto: 'Telefonía fija / Voz (VoIP)', sintoma: 'Se verifican inconvenientes en el servicio de telefonía fija por corte de energía en zona', causa: 'Corte de energía en zona', speech: 'Sr./Sra. Le informamos que, producto de un corte de energía eléctrica, se detectan problemas en el servicio de telefonía fija de su zona. Nuestro equipo especializado se encuentra trabajando para resolverlo. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Proveniente de plataformas / core', producto: 'Telefonía fija / Voz (VoIP)', sintoma: 'Se verifican inconvenientes en el servicio de telefonía fija provenientes de plataformas o core de voz fija', causa: 'Plataformas de telefonía fija', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en una de nuestras plataformas que brindan servicio a la telefonía fija. Nuestro equipo especializado se encuentra trabajando para solucionarlo y poder brindarle así, un mejor servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
            ]
        },
        tv_acceso: {
            label: 'Servicio TV — Acceso',
            type: 'tv',
            netElement: 'Acceso',
            fallas: [
                { falla: 'Conexión al servicio', producto: 'Movistar TV (Acceso)', sintoma: '(Código xxxip) Se verifican inconvenientes en el acceso al servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta el acceso al servicio. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Autenticación de usuario', producto: 'Movistar TV (Acceso)', sintoma: '(código GCX1) 100IP - Se verifican inconvenientes en la autenticación de usuario.', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta el acceso al servicio. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'No se pudo obtener dirección IP', producto: 'Movistar TV (Acceso)', sintoma: '(Código xxxip) Se verifican inconvenientes en el acceso al servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta el acceso al servicio. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_audio: {
            label: 'Servicio TV — Audio',
            type: 'tv',
            netElement: 'Audio',
            fallas: [
                { falla: 'Desfasaje de audio', producto: 'Movistar TV (Audio)', sintoma: '(Código xxxip) Se verifica problema de desfasaje de audio en el servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta la correcta reproducción de audio en la totalidad de los contenidos. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Distorsionamiento de audio', producto: 'Movistar TV (Audio)', sintoma: '(Código xxxip) Se verifica problema de distorsionamiento de audio en el servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta la correcta reproducción de audio en la totalidad de los contenidos. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Sin audio en canal particular', producto: 'Movistar TV (Audio)', sintoma: '(Código xxxip) Se verifica problema de audio en el servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta la correcta reproducción de audio en el (Canal/Contenido). Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_audio_video: {
            label: 'Servicio TV — Audio y video',
            type: 'tv',
            netElement: 'Audio y video',
            fallas: [
                { falla: 'Falla de audio y video intermitente', producto: 'Movistar TV (Señal del canal xxxx)', sintoma: '(Código xxxip) Se verifica falla de audio y video intermitente en la señal', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta la correcta recepción y reproducción de audio y video en la señal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Degradación de señal audio y video', producto: 'Movistar TV (Señal del canal xxxx)', sintoma: '(Código xxxip) Se verifica degradación de audio y video en el servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado inconvenientes en la señal de audio y video del canal/contenido. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Sin audio ni video', producto: 'Movistar TV (Señal del canal xxxx)', sintoma: '(Código xxxip) Se verifica corte total de audio y video en el servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un corte en la señal de audio y video del servicio. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_entorno: {
            label: 'Servicio TV — Entorno del usuario',
            type: 'tv',
            netElement: 'Entorno de usuario',
            fallas: [
                { falla: 'Cierre espontáneo', producto: 'Movistar TV (Entorno de usuario)', sintoma: 'Se verifica el cierre automático de la aplicación Movistar Play.', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta el uso de la aplicación Movistar Play. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Lentitud generalizada', producto: 'Movistar TV', sintoma: 'Se verifica lentitud generalizada en el uso de la aplicación', causa: 'A determinar', speech: 'Sr./Sra: Le informamos, que, posiblemente perciba lentitud en el uso de la aplicación Movistar Play/Movistar TV. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Menú contextual app', producto: 'Movistar TV (Entorno de usuario)', sintoma: 'Se verifica problemas en despliegue y uso del menú lateral', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta el uso de la aplicación Movistar Play. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Transmisión de mensajes a usuario', producto: 'Movistar TV (Entorno de usuario)', sintoma: 'Se verifica problemas en visualización de mensajes de Servicio', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta la visualización de mensajería del servicio. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Netflix', producto: 'Movistar TV (Entorno de usuario)', sintoma: '(Código xxxip) Se verifican fallas en ingreso a la aplicación Netflix', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en el ingreso a la aplicación Netflix en su Set Top Box. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_grilla: {
            label: 'Servicio TV — Grilla',
            type: 'tv',
            netElement: 'Grilla',
            fallas: [
                { falla: 'No actualiza grilla', producto: 'Movistar TV (Grilla)', sintoma: '(Código xxxip) Se verifica inconveniente sobre la actualización de la Grilla', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta al correcto uso de la Grilla del servicio. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Cambio de canal no coincide', producto: 'Movistar TV (Grilla)', sintoma: 'Se verifican inconvenientes en la congruencia de grilla y sus respectivos canales', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta al correcto funcionamiento de la Grilla y sus respectivos canales. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Cambio de canal → pantalla negra', producto: 'Movistar TV (Grilla)', sintoma: 'Se verifican fallas en cambio de canal, derivando a pantalla negra', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta al correcto uso de la Grilla del servicio. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_imagen: {
            label: 'Servicio TV — Imagen',
            type: 'tv',
            netElement: 'Imagen',
            fallas: [
                { falla: 'Pantalla negra', producto: 'Movistar TV (Señal del canal xxxx)', sintoma: '(Código xxxip) Se verifican inconvenientes en la imagen, derivando a pantalla negra', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la recepción del canal XXXX, derivando en pantalla negra. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Intermitencias solares', producto: 'Movistar TV (Interferencias solares)', sintoma: 'Se verifican posibles intermitencias momentáneas en Movistar TV por interferencias solares, afectando la recepción de la señal.', causa: 'Interferencias solares', speech: 'Sr./Sra: Le confirmo que hemos verificado posibles intermitencias momentáneas en la recepción de canales de Movistar TV, a causa de interferencias solares. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente la fecha estimada de solución', place: 'PAÍS', incidence: 'Sin evento asociado', regions: [45], schedule: { day: 'today', start: '09:00', finish: '17:00', estimatedDays: 0, estimatedHours: 8, estimatedMinutes: 0 } },
                { falla: 'Pantalla azul', producto: 'Movistar TV (Señal del canal xxxx)', sintoma: '(Código xxxip) Se verifican inconvenientes en la imagen, derivando a pantalla azul', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la recepción del canal XXXX, derivando en pantalla azul. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Pixelación', producto: 'Movistar TV (Señal del canal xxxx)', sintoma: '(cód. xxxip) Se verifica falla de video, obteniendo pixelación de imagen', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en el video, pudiendo observarse pixelación de imagen. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Congelamiento / Freezado', producto: 'Movistar TV (Señal del canal xxxx)', sintoma: '(cód. xxxip) Se verifica falla de video, obteniendo congelamiento de imagen', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en el video, pudiendo observarse intervalos de congelamiento de imagen. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_provision: {
            label: 'Servicio TV — Provisionamiento',
            type: 'tv',
            netElement: 'Provisionamiento',
            fallas: [
                { falla: 'Compras no reflejadas en dispositivos', producto: 'Movistar TV (Compras)', sintoma: '(cód. xxxip) Se verifican problemas con la reproducción de las compras en los distintos dispositivos', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la reproducción entre distintos dispositivos, de contenido adquirido en Alquileres. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Error al realizar compras', producto: 'Movistar TV (Compras)', sintoma: '(cód. GCP12 400IP) Se verifican problemas en la compra de contenido', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la compra de contenidos. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Contenido bloqueado en canal particular', producto: 'Movistar TV (Control Parental)', sintoma: '(cód. GCN8 201IP) Se verifican problemas de bloqueo Parental de canal/es', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos verificado inconvenientes que derivan en un bloqueo de canal XXXX. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'No disponible canal para el paquete', producto: 'Movistar TV (Provisionamiento)', sintoma: '(cód. GCN9 202IP) Se verifican problemas de indisponibilidad de canales de paquetes de compras.', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos verificado inconvenientes que derivan en la correcta visualización de canales de paquetes de compras. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Canal no disponible (causas ajenas)', producto: 'Movistar TV (Indisponibilidad de canales)', sintoma: '(cód. GCN10 203IP) Se verifica indisponibilidad de canal/contenido XXXX de manera temporal por motivos ajenos al servicio', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la visualización del Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Subtítulo (activación/desactivación/desfasaje)', producto: 'Movistar TV (Subtítulo del contenido LIVE/Vod)', sintoma: 'Se verifican inconvenientes en la correcta visualización de Subtítulos', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la correcta visualización de subtítulos del Contenido/Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Pin parental', producto: 'Movistar TV (Pin Parental)', sintoma: '(Código xxxip) Se verifican inconvenientes con el PIN Parental', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla con el servicio del PIN Parental, por lo que, posiblemente, no podrá ver el Contenido/Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Pin de compra', producto: 'Movistar TV (Pin de compras)', sintoma: '(Código xxxip) Se verifican inconvenientes con el PIN de Compras', causa: 'Plataformas', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla con el servicio del PIN de Compras, el cual afecta la obtención de contenido del Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_reproduccion: {
            label: 'Servicio TV — Reproducción',
            type: 'tv',
            netElement: 'Reproducción',
            fallas: [
                { falla: 'Máximo de reproducciones alcanzado', producto: 'Movistar TV (Provisionamiento)', sintoma: '(cód. GCN10 203IP) Se verifica indisponibilidad de canal/contenido por exceso de reproducciones', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la visualización del Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Buffer continuo (no inicia)', producto: 'Movistar TV (Reproducción)', sintoma: '(Código xxxip) Se verifican inconvenientes en la reproducción del servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la correcta visualización del Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'VOD contenido trabado', producto: 'Movistar TV (Reproducción)', sintoma: '(Código xxxip) Se verifican fallas en la reproducción del contenido Video On Demand', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la correcta visualización del Contenido/Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Señal de origen degradada', producto: 'Movistar TV (Reproducción)', sintoma: 'Se verifican fallas en la señal, desde Origen del Evento/Canal Live', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla desde origen, en la transmisión de la señal del Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'No se puede retroceder/Últimas 24 hs', producto: 'Movistar TV (Reproducción)', sintoma: '(Código xxxip) Se verifican inconvenientes con la funcionalidad de retroceso de contenido "Últimas 24 hs"', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado inconvenientes con la funcionalidad de reproducción "Últimas 24 hs". Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'No se puede pausar contenido Live', producto: 'Movistar TV (Reproducción)', sintoma: '(Código xxxip) Se verifican inconvenientes con la funcionalidad de pausa de contenido Live', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la funcionalidad de pausa del Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Espera excesiva al presionar Play', producto: 'Movistar TV (Reproducción)', sintoma: '(Código xxxip) Se verifican inconvenientes en la reproducción del servicio', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en la funcionalidad de retroceso del Evento/Canal. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_stb: {
            label: 'Servicio TV — Set Top Box',
            type: 'tv',
            netElement: 'Set top Box',
            fallas: [
                { falla: 'Wizard de conexión Opch', producto: 'Movistar TV (Set Top Box)', sintoma: '(Código xxxip) Se verifican fallas en el asistente de conexión del Set top Box', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado un inconveniente en el asistente de conexión de su Set-top box. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'No conecta', producto: 'Movistar TV (Set Top Box)', sintoma: '(Código xxxip) Se verifican fallas en conexión del Set Top Box', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado un inconveniente en la conexión de su Set-top box. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Falla general / cambio de canal / trabado', producto: 'Movistar TV (Set Top Box)', sintoma: '(Código xxxip) Se verifican inconvenientes de uso del Set top Box', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en el uso de su Set-top box. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
                { falla: 'Reinicio automático', producto: 'Movistar TV (Set Top Box)', sintoma: '(Código xxxip) Se verifican fallas de reinicio automático del Set top Box', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos verificado una falla en el uso de su Set-top box. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución' },
            ]
        },
        tv_conexion_segura: {
            label: 'Servicio TV — Conexión Segura',
            type: 'tv',
            netElement: 'Conexión Segura',
            fallas: [
                { falla: 'Bloqueo en todas las páginas (No navega)', producto: 'Conexión Segura (Bloqueo de páginas - No Navega)', sintoma: 'Se verifican inconvenientes de bloqueo, en todas las páginas visitadas, no permitiendo continuar con la navegación web', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta a la correcta navegación de sus dispositivos. Nuestro equipo especializado está trabajando para solucionarlo y poder brindar así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'Bloqueo en todas las páginas (Navega)', producto: 'Conexión Segura (Bloqueo de páginas - Navega)', sintoma: 'Se verifican inconvenientes de bloqueo, en todas las páginas visitadas, no permitiendo continuar con la navegación web', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta a la correcta navegación de sus dispositivos. Nuestro equipo especializado está trabajando para solucionarlo y poder brindar así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'No bloquea páginas maliciosas', producto: 'Conexión Segura (No bloquea páginas maliciosas)', sintoma: 'Se verifican inconvenientes en los bloqueos a páginas maliciosas', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta al bloqueo de páginas maliciosas en sus dispositivos. Nuestro equipo especializado está trabajando para solucionarlo y poder brindar así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'Fallas en altas/bajas de servicio', producto: 'Conexión Segura (Inconvenientes en altas y bajas)', sintoma: 'Se verifican inconvenientes en la alta y baja de servicio Conexión Segura', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta a los cambios de Conexión Segura sobre su línea. Nuestro equipo especializado está trabajando para solucionarlo y poder brindar así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'Otras fallas', producto: 'Conexión Segura (FALLA xxxx)', sintoma: 'Se verifican inconvenientes sobre el servicio afectando XXXX', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta al servicio de Conexión Segura. Nuestro equipo especializado está trabajando para solucionarlo y poder brindar así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
            ]
        },
        tv_plataformas: {
            label: 'Plataformas Externas / OTT',
            type: 'plataformas',
            netElement: 'Plataformas externas',
            fallas: [
                { falla: 'Facebook', producto: 'Plataforma externa (Facebook)', sintoma: 'Se verifican inconvenientes en la plataforma Facebook', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en Facebook el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Instagram', producto: 'Plataforma externa (Instagram)', sintoma: 'Se verifican inconvenientes en la plataforma Instagram', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en Instagram el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'WhatsApp', producto: 'Plataforma externa (WhatsApp)', sintoma: 'Se verifican inconvenientes en la plataforma WhatsApp', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en WhatsApp el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Twitter', producto: 'Plataforma externa (Twitter)', sintoma: 'Se verifican inconvenientes en la plataforma Twitter', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en Twitter el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Snapchat', producto: 'Plataforma externa (Snapchat)', sintoma: 'Se verifican inconvenientes en la plataforma Snapchat', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en Snapchat el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'LinkedIn', producto: 'Plataforma externa (LinkedIn)', sintoma: 'Se verifican inconvenientes en la plataforma LinkedIn', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en LinkedIn el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Telegram', producto: 'Plataforma externa (Telegram)', sintoma: 'Se verifican inconvenientes en la plataforma Telegram', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en Telegram el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Skype', producto: 'Plataforma externa (Skype)', sintoma: 'Se verifican inconvenientes en la plataforma Skype', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en Skype el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Badoo', producto: 'Plataforma externa (Badoo)', sintoma: 'Se verifican inconvenientes en la plataforma Badoo', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en Badoo el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
                { falla: 'Tinder', producto: 'Plataforma externa (Tinder)', sintoma: 'Se verifican inconvenientes en la plataforma Tinder', causa: 'Causas ajenas a nuestro servicio', speech: 'Sr./Sra. Le confirmo que hemos detectado un incidente en Tinder el cual es independiente a nuestros servicios. Le pedimos por favor, que aguarde hasta que se restablezca el servicio. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.' },
            ]
        },
        tv_happiness_score: {
            label: 'Servicio TV — Happiness score',
            type: 'tv',
            netElement: 'Reproducción',
            fallas: [
                { falla: 'Baja calidad de servicio', producto: 'Movistar TV (Imagen y sonido)', sintoma: 'Se verifica baja calidad en el servicio, tanto en imagen como sonido', causa: 'A determinar', speech: 'Sr./Sra: Le informamos que registramos una falla técnica temporal que afecta la calidad de imagen y sonido en Movistar TV. Nuestro equipo especializado ya está trabajando para solucionarlo. Lamentamos las molestias ocasionadas y trabajamos para brindarle el mejor servicio  -- Informa al cliente, la fecha estimada de solución' }
            ]
        },
        gpon: {
            label: 'Movistar en casa — Internet GPON',
            type: 'gpon',
            netElement: 'GPON',
            fallas: [
                { falla: 'Sin servicio de internet', producto: 'Movistar en casa (Internet GPON)', sintoma: 'Se verifican inconvenientes en el servicio de internet por fibra óptica (GPON), sin conectividad', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta el servicio de internet en su zona. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'Intermitencia / Cortes frecuentes', producto: 'Movistar en casa (Internet GPON)', sintoma: 'Se verifican inconvenientes de intermitencia en el servicio de internet por fibra óptica (GPON)', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que genera intermitencia en el servicio de internet en su zona. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'Velocidad degradada', producto: 'Movistar en casa (Internet GPON)', sintoma: 'Se verifican inconvenientes de degradación de velocidad en el servicio de internet por fibra óptica (GPON)', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta la velocidad del servicio de internet en su zona. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'Corte de fibra óptica', producto: 'Movistar en casa (Internet GPON)', sintoma: 'Se verifican inconvenientes en el servicio de internet por corte de fibra óptica en la zona', causa: 'Corte de fibra óptica', speech: 'Sr./Sra: Le confirmo que se ha verificado un corte de fibra óptica que afecta el servicio de internet en su zona. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'Problemas con ONT/Router', producto: 'Movistar en casa (Internet GPON)', sintoma: 'Se verifican inconvenientes en el equipo ONT/Router del servicio de internet por fibra óptica', causa: 'A determinar', speech: 'Sr./Sra: Le confirmo que hemos detectado un incidente que afecta el funcionamiento del equipo de internet en su zona. Nuestro equipo especializado está trabajando para solucionarlo y poder brindarle así, un mejor servicio. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
                { falla: 'Corte de energía en zona', producto: 'Movistar en casa (Internet GPON)', sintoma: 'Se verifican inconvenientes en el servicio de internet por corte de energía eléctrica en la zona', causa: 'Corte de energía en zona', speech: 'Sr./Sra: Le informamos que, producto de un corte de energía eléctrica, se detectan problemas con el servicio de internet en su zona. Nuestro equipo especializado está trabajando para solucionarlo. Les pedimos disculpas por las molestias ocasionadas. -- Informa al cliente, la fecha estimada de solución.' },
            ]
        },
    };
    const GUARDAR_URL = @json(route('lista-mensajes.guardar'));
    const SWAP_UPLOAD_URL = @json(route('lista-mensajes.swap.upload'));
    const INDEX_URL = @json(($grupo ?? 'gdi') === 'mit' ? route('mit.lista-mensajes.index') : route('lista-mensajes.index'));
    const RETURN_TO_URL = @json($returnToUrl ?? null);
    const MIR_DATA_BASE_URL = @json(url('gdi/lista-mensajes/mir-afectacion'));
    const IS_EDIT_MODE = @json($modo === 'editar');
    const IS_MIT_MODE = @json(($grupo ?? 'gdi') === 'mit');
    const ACTION = @json($action ?? 'create');

    function formatNocTicketReferenceDisplay(value = '') {
        return String(value || '')
            .trim()
            .replace(/\bUDO[\s\-_\/:#]*0*(\d+)/i, (_, digits) => `UDO ${String(digits).replace(/^0+/, '') || '0'}`);
    }

    function resultRedirectUrl() {
        return RETURN_TO_URL || (INDEX_URL + '?saved=1&refresh=' + Date.now());
    }

    const EMPTY_NET_ELEMENT_PRODUCT_HINT = 'Se autocompleta con elemento de red / plataforma';
    let SUCCESS_TITLE = 'Lista creada';
    let SUCCESS_MSG = 'La lista se generó correctamente en LMSJ.';
    let LOADING_DONE = '¡Lista generada correctamente!';
    let LOADING_TITLE = 'Generando evento';
    let LOADING_VALIDATE_STATUS = 'Validando datos del formulario...';
    let LOADING_SAVE_STATUS = 'Guardando en la base de datos local...';
    let LOADING_SEND_STATUS = 'Procesando en LMSJ y sincronizando Oracle...';
    let SENT_WARNING_TITLE = 'Evento enviado';
    let SENT_WARNING_STATUS = 'Evento enviado';
    let LOADING_SUBTITLES = {
        1: 'Preparando datos del formulario...',
        2: 'Guardando en base de datos local...',
        3: 'Conectando con el servidor de LMSJ...',
        4: '¡Proceso completado!'
    };
    if (IS_EDIT_MODE) {
        if (ACTION === 'close') {
            SUCCESS_TITLE = 'Lista cerrada';
            SUCCESS_MSG = 'La lista se ha cerrado satisfactoriamente en LMSJ.';
            LOADING_DONE = '¡Cierre procesado correctamente!';
            LOADING_TITLE = 'Cerrando evento';
            LOADING_SAVE_STATUS = 'Guardando el cierre en la base de datos local...';
            LOADING_SEND_STATUS = 'Procesando cierre en LMSJ y sincronizando Oracle...';
            SENT_WARNING_TITLE = 'Cierre enviado';
            SENT_WARNING_STATUS = 'Cierre enviado';
            LOADING_SUBTITLES = {
                1: 'Preparando cierre del evento...',
                2: 'Guardando cierre en base de datos local...',
                3: 'Procesando cierre en el servidor de LMSJ...',
                4: '¡Cierre completado!'
            };
        } else {
            SUCCESS_TITLE = 'Lista actualizada';
            SUCCESS_MSG = 'La lista se ha actualizado correctamente en LMSJ.';
            LOADING_DONE = '¡Actualización procesada correctamente!';
            LOADING_TITLE = 'Actualizando evento';
            LOADING_SAVE_STATUS = 'Guardando la actualización en la base de datos local...';
            LOADING_SEND_STATUS = 'Procesando actualización en LMSJ y sincronizando Oracle...';
            SENT_WARNING_TITLE = 'Actualización enviada';
            SENT_WARNING_STATUS = 'Actualización enviada';
            LOADING_SUBTITLES = {
                1: 'Preparando actualización del evento...',
                2: 'Guardando actualización en base de datos local...',
                3: 'Procesando actualización en el servidor de LMSJ...',
                4: '¡Actualización completada!'
            };
        }
    }
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;
    const PRODUCT_AUTO_BOLD_PATTERN = [
        '\\bTelefon[ií]a\\s+fija\\s*\\/\\s*Voz\\b',
        '\\bMovistar\\s+TV\\b',
        '\\bMovistar\\s+en\\s+casa\\b',
        '\\bPlataforma(?:s)?\\s+externa(?:s)?\\b',
        '\\b(?:2G|3G|4G|5G)(?:\\s*(?:\\/|,|y)\\s*(?:2G|3G|4G|5G))*\\b',
    ].join('|');
    const MOBILE_NET_ELEMENT_SET = new Set(['2G', '3G', '4G', '5G']);
    const NET_ELEMENT_FIELD_META = {
        default: { label: 'Elemento de red / Plataforma', icon: 'fa-server' },
        element: { label: 'Elemento de red / Plataforma', icon: 'fa-server' },
        platform: { label: 'Plataformas', icon: 'fa-puzzle-piece' },
    };
    const PRESET_BADGE_ICONS = {
        swap: 'fa-file-excel',
        libre: 'fa-pen',
        telefonia_fija: 'fa-phone',
        tv_acceso: 'fa-sign-in-alt',
        tv_audio: 'fa-volume-up',
        tv_audio_video: 'fa-photo-video',
        tv_entorno: 'fa-user',
        tv_grilla: 'fa-th-large',
        tv_imagen: 'fa-image',
        tv_provision: 'fa-cogs',
        tv_reproduccion: 'fa-play-circle',
        tv_stb: 'fa-tv',
        tv_conexion_segura: 'fa-shield-alt',
        tv_plataformas: 'fa-layer-group',
        tv_happiness_score: 'fa-smile',
        gpon: 'fa-network-wired',
    };
    function submitToLaravel(form) {
        const fd = new FormData(form);
        const presetTypeSelect = document.getElementById('eventPresetType');
        const resolvedPresetKey = presetTypeSelect?.value
            || (typeof getResolvedPresetKey === 'function' ? getResolvedPresetKey() : '')
            || '';
        if (resolvedPresetKey) {
            fd.set('preset_key', resolvedPresetKey);
        }
        const currentIncidence = (fd.get('incidence') || '').toString().trim();
        if (!currentIncidence.startsWith('No generar Remedy -')) {
            fd.set('incidence', 'No generar Remedy - ' + currentIncidence);
        }
        fd.delete('_token');
        return fetch(GUARDAR_URL, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': CSRF_TOKEN,
                'Accept': 'application/json',
            },
            body: fd,
        }).then(async (response) => {
            const payload = await response.json().catch(() => null);

            if (payload) {
                if (!response.ok) {
                    payload.success = false;
                } else if (typeof payload.success === 'undefined') {
                    payload.success = true;
                }

                if (!payload.message && !response.ok) {
                    payload.message = `Error HTTP ${response.status} al procesar la lista.`;
                }

                return payload;
            }

            return {
                success: false,
                message: response.ok
                    ? 'El servidor devolvió una respuesta inválida.'
                    : `Error HTTP ${response.status} al procesar la lista.`,
            };
        });
    }
    document.addEventListener('DOMContentLoaded', function () {
        // Sidebar
        const hint = document.getElementById('sidebarHint');
        const trigger = document.getElementById('sidebarTrigger');
        if (hint) hint.addEventListener('click', () => { document.body.classList.remove('sidebar-collapse'); document.body.classList.add('sidebar-open'); });
        if (trigger) trigger.addEventListener('mouseenter', () => { document.body.classList.remove('sidebar-collapse'); document.body.classList.add('sidebar-open'); });
        // Particles
        const pContainer = document.getElementById('particles');
        if (pContainer) {
            const c = document.createElement('canvas');
            c.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:1';
            pContainer.replaceWith(c);
            const ctx = c.getContext('2d');
            let particles = [];
            function resize() { c.width = window.innerWidth; c.height = window.innerHeight; }
            resize(); window.addEventListener('resize', resize);
            for (let i = 0; i < 25; i++) particles.push({ x: Math.random() * c.width, y: Math.random() * c.height, size: Math.random() * 2 + .5, speedX: (Math.random() - .5) * .3, speedY: (Math.random() - .5) * .3, opacity: Math.random() * .4 + .1 });
            function animate() {
                ctx.clearRect(0, 0, c.width, c.height);
                particles.forEach(p => {
                    p.x += p.speedX; p.y += p.speedY;
                    if (p.x < 0) p.x = c.width; if (p.x > c.width) p.x = 0;
                    if (p.y < 0) p.y = c.height; if (p.y > c.height) p.y = 0;
                    ctx.beginPath(); ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
                    ctx.fillStyle = `rgba(168,85,247,${p.opacity})`; ctx.fill();
                });
                requestAnimationFrame(animate);
            }
            animate();
        }
        const presetTypeSelect = document.getElementById('eventPresetType');
        const simpleSelectPickerRegistry = new Map();
        let simpleSelectPickerDocumentBindingsReady = false;
        // Ubicación: Provincia + Localidades
        var simpleSelectPickersReady = false;
        const PROVINCES = [
            'BUENOS AIRES', 'CABA', 'CATAMARCA', 'CHACO', 'CHUBUT', 'CÓRDOBA', 'CORRIENTES',
            'ENTRE RÍOS', 'FORMOSA', 'JUJUY', 'LA PAMPA', 'LA RIOJA', 'MENDOZA', 'MISIONES',
            'NEUQUÉN', 'RÍO NEGRO', 'SALTA', 'SAN JUAN', 'SAN LUIS', 'SANTA CRUZ', 'SANTA FE',
            'SANTIAGO DEL ESTERO', 'TIERRA DEL FUEGO', 'TUCUMÁN', 'PAÍS'
        ];
        const PROVINCES_LABELS = {
            'BUENOS AIRES': 'Buenos Aires', 'CABA': 'CABA', 'CATAMARCA': 'Catamarca', 'CHACO': 'Chaco',
            'CHUBUT': 'Chubut', 'CÓRDOBA': 'Córdoba', 'CORRIENTES': 'Corrientes', 'ENTRE RÍOS': 'Entre Ríos',
            'FORMOSA': 'Formosa', 'JUJUY': 'Jujuy', 'LA PAMPA': 'La Pampa', 'LA RIOJA': 'La Rioja',
            'MENDOZA': 'Mendoza', 'MISIONES': 'Misiones', 'NEUQUÉN': 'Neuquén', 'RÍO NEGRO': 'Río Negro',
            'SALTA': 'Salta', 'SAN JUAN': 'San Juan', 'SAN LUIS': 'San Luis', 'SANTA CRUZ': 'Santa Cruz',
            'SANTA FE': 'Santa Fe', 'SANTIAGO DEL ESTERO': 'Santiago del Estero',
            'TIERRA DEL FUEGO': 'Tierra del Fuego', 'TUCUMÁN': 'Tucumán', 'PAÍS': 'País (Nacional)'
        };
        const COUNTRIES = [
            'AFGANISTÁN', 'ALBANIA', 'ALEMANIA', 'ANDORRA', 'ANGOLA', 'ANTIGUA Y BARBUDA',
            'ARABIA SAUDITA', 'ARGELIA', 'ARMENIA', 'AUSTRALIA', 'AUSTRIA', 'AZERBAIYÁN',
            'BAHAMAS', 'BANGLADÉS', 'BARBADOS', 'BARÉIN', 'BÉLGICA', 'BELICE', 'BENÍN',
            'BIELORRUSIA', 'BOLIVIA', 'BOSNIA Y HERZEGOVINA', 'BOTSUANA', 'BRASIL', 'BRUNÉI',
            'BULGARIA', 'BURKINA FASO', 'BURUNDI', 'BUTÁN', 'CABO VERDE', 'CAMBOYA',
            'CAMERÚN', 'CANADÁ', 'CATAR', 'CHAD', 'CHILE', 'CHINA', 'CHIPRE',
            'CIUDAD DEL VATICANO', 'COLOMBIA', 'COMORAS', 'COREA DEL NORTE', 'COREA DEL SUR',
            'COSTA DE MARFIL', 'COSTA RICA', 'CROACIA', 'CUBA', 'DINAMARCA', 'DOMINICA',
            'ECUADOR', 'EGIPTO', 'EL SALVADOR', 'EMIRATOS ÁRABES UNIDOS', 'ERITREA',
            'ESLOVAQUIA', 'ESLOVENIA', 'ESPAÑA', 'ESTADOS UNIDOS', 'ESTONIA', 'ETIOPÍA',
            'FILIPINAS', 'FINLANDIA', 'FIYI', 'FRANCIA', 'GABÓN', 'GAMBIA', 'GEORGIA',
            'GHANA', 'GRANADA', 'GRECIA', 'GUATEMALA', 'GUINEA', 'GUINEA BISÁU',
            'GUINEA ECUATORIAL', 'GUYANA', 'HAITÍ', 'HONDURAS', 'HUNGRÍA', 'INDIA',
            'INDONESIA', 'IRAK', 'IRÁN', 'IRLANDA', 'ISLANDIA', 'ISLAS MARSHALL',
            'ISLAS SALOMÓN', 'ISRAEL', 'ITALIA', 'JAMAICA', 'JAPÓN', 'JORDANIA',
            'KAZAJISTÁN', 'KENIA', 'KIRGUISTÁN', 'KIRIBATI', 'KUWAIT', 'LAOS', 'LESOTO',
            'LETONIA', 'LÍBANO', 'LIBERIA', 'LIBIA', 'LIECHTENSTEIN', 'LITUANIA',
            'LUXEMBURGO', 'MADAGASCAR', 'MALASIA', 'MALAWI', 'MALDIVAS', 'MALÍ', 'MALTA',
            'MARRUECOS', 'MAURICIO', 'MAURITANIA', 'MÉXICO', 'MICRONESIA', 'MOLDAVIA',
            'MÓNACO', 'MONGOLIA', 'MONTENEGRO', 'MOZAMBIQUE', 'NAMIBIA', 'NAURU', 'NEPAL',
            'NICARAGUA', 'NÍGER', 'NIGERIA', 'NORUEGA', 'NUEVA ZELANDA', 'OMÁN',
            'PAÍSES BAJOS', 'PAKISTÁN', 'PALAOS', 'PANAMÁ', 'PAPÚA NUEVA GUINEA',
            'PARAGUAY', 'PERÚ', 'POLONIA', 'PORTUGAL', 'REINO UNIDO',
            'REPÚBLICA CENTROAFRICANA', 'REPÚBLICA CHECA', 'REPÚBLICA DEL CONGO',
            'REPÚBLICA DEMOCRÁTICA DEL CONGO', 'REPÚBLICA DOMINICANA', 'RUANDA', 'RUMANÍA',
            'RUSIA', 'SAMOA', 'SAN CRISTÓBAL Y NIEVES', 'SAN MARINO',
            'SAN VICENTE Y LAS GRANADINAS', 'SANTA LUCÍA', 'SANTO TOMÉ Y PRÍNCIPE',
            'SENEGAL', 'SERBIA', 'SEYCHELLES', 'SIERRA LEONA', 'SINGAPUR', 'SIRIA',
            'SOMALIA', 'SRI LANKA', 'SUAZILANDIA', 'SUDÁFRICA', 'SUDÁN', 'SUDÁN DEL SUR',
            'SUECIA', 'SUIZA', 'SURINAM', 'TAILANDIA', 'TANZANIA', 'TAYIKISTÁN',
            'TIMOR ORIENTAL', 'TOGO', 'TONGA', 'TRINIDAD Y TOBAGO', 'TÚNEZ',
            'TURKMENISTÁN', 'TURQUÍA', 'TUVALU', 'UCRANIA', 'UGANDA', 'URUGUAY',
            'UZBEKISTÁN', 'VANUATU', 'VENEZUELA', 'VIETNAM', 'YEMEN', 'YIBUTI',
            'ZAMBIA', 'ZIMBABUE'
        ];
        const COUNTRIES_LABELS = {};
        COUNTRIES.forEach(c => {
            COUNTRIES_LABELS[c] = titleCaseString(c);
        });
        COUNTRIES_LABELS['ESTADOS UNIDOS'] = 'Estados Unidos';
        COUNTRIES_LABELS['REINO UNIDO'] = 'Reino Unido';
        COUNTRIES_LABELS['PAÍSES BAJOS'] = 'Países Bajos';
        COUNTRIES_LABELS['CIUDAD DEL VATICANO'] = 'Ciudad del Vaticano';
        COUNTRIES_LABELS['EMIRATOS ÁRABES UNIDOS'] = 'Emiratos Árabes Unidos';
        const PROVINCE_ALIASES = {
            'BUENOS AIRES': 'BUENOS AIRES',
            'BS AS': 'BUENOS AIRES',
            'BS. AS.': 'BUENOS AIRES',
            'CABA': 'CABA',
            'CAPITAL FEDERAL': 'CABA',
            'CATAMARCA': 'CATAMARCA',
            'CHACO': 'CHACO',
            'CHUBUT': 'CHUBUT',
            'CORDOBA': 'CÓRDOBA',
            'CÓRDOBA': 'CÓRDOBA',
            'CORRIENTES': 'CORRIENTES',
            'ENTRE RIOS': 'ENTRE RÍOS',
            'ENTRE RÍOS': 'ENTRE RÍOS',
            'FORMOSA': 'FORMOSA',
            'JUJUY': 'JUJUY',
            'LA PAMPA': 'LA PAMPA',
            'LA RIOJA': 'LA RIOJA',
            'MENDOZA': 'MENDOZA',
            'MISIONES': 'MISIONES',
            'NEUQUEN': 'NEUQUÉN',
            'NEUQUÉN': 'NEUQUÉN',
            'RIO NEGRO': 'RÍO NEGRO',
            'RÍO NEGRO': 'RÍO NEGRO',
            'SALTA': 'SALTA',
            'SAN JUAN': 'SAN JUAN',
            'SAN LUIS': 'SAN LUIS',
            'SANTA CRUZ': 'SANTA CRUZ',
            'SANTA FE': 'SANTA FE',
            'SANTIAGO DEL ESTERO': 'SANTIAGO DEL ESTERO',
            'TIERRA DEL FUEGO': 'TIERRA DEL FUEGO',
            'TUCUMAN': 'TUCUMÁN',
            'TUCUMÁN': 'TUCUMÁN',
            'PAIS': 'PAÍS',
            'PAÍS': 'PAÍS',
        };
        let locationRowCount = 1;
        const placeHiddenField = document.getElementById('placeHidden');
        const initialStoredPlace = placeHiddenField?.value || '';
        const regionCheckboxes = Array.from(document.querySelectorAll('input[name="region[]"]'));
        const countryRegionCheckbox = document.querySelector('input[name="region[]"][value="45"]');
        function normalizeProvinceKey(value = '') {
            return String(value ?? '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/\s+/g, ' ')
                .trim()
                .toUpperCase();
        }
        function canonicalizeProvinceValue(value = '') {
            let cleanValue = String(value ?? '').replace(/<\/?[^>]+(>|$)/g, "").trim();
            if (!cleanValue) {
                return '';
            }
            if (PROVINCES.includes(cleanValue)) {
                return cleanValue;
            }
            const normalizedValue = normalizeProvinceKey(cleanValue);
            return PROVINCE_ALIASES[normalizedValue] || cleanValue;
        }
        function titleCaseWord(word) {
            if (!word) return '';
            return word.charAt(0).toLocaleUpperCase('es-AR') + word.slice(1).toLocaleLowerCase('es-AR');
        }
        function titleCaseString(value) {
            return String(value ?? '').split(' ').map(titleCaseWord).join(' ');
        }
        function normalizeLocalitiesInputValue(value = '') {
            const rawValue = String(value ?? '').replace(/[\r\n]+/g, ', ');
            const hasTrailingSeparator = /(?:,\s*|;\s*|\/\s*|\|\s*|\s-\s*)$/.test(rawValue);
            const normalized = rawValue
                .split(/\s*(?:,|;|\/|\||\s-\s)\s*/g)
                .map(part => titleCaseString(part.replace(/\s+/g, ' ').trim()))
                .filter(Boolean)
                .join(', ');
            if (hasTrailingSeparator) {
                return normalized ? `${normalized}, ` : '';
            }
            return normalized;
        }
        function sanitizeLocalitiesForStorage(value = '') {
            return normalizeLocalitiesInputValue(value).replace(/,\s*$/, '').trim();
        }
        function formatNaturalList(items = []) {
            const cleanItems = items.map(item => item.trim()).filter(Boolean);
            if (cleanItems.length <= 1) return cleanItems[0] || '';
            const last = cleanItems[cleanItems.length - 1];
            const useE = /^(i|hi(?!e|a))/i.test(last);
            const conjunction = useE ? 'e' : 'y';
            if (cleanItems.length === 2) return `${cleanItems[0]} ${conjunction} ${last}`;
            return `${cleanItems.slice(0, -1).join(', ')} ${conjunction} ${last}`;
        }
        function splitTopLevelPlaceParts(value = '') {
            const parts = [];
            let current = '';
            let depth = 0;
            for (let i = 0; i < value.length; i++) {
                const char = value[i];
                if (depth === 0 && value.slice(i, i + 3) === ' y ') {
                    if (current.trim()) {
                        parts.push(current.trim());
                    }
                    current = '';
                    i += 2;
                    continue;
                }
                if (depth === 0 && char === ',') {
                    if (current.trim()) {
                        parts.push(current.trim());
                    }
                    current = '';
                    continue;
                }
                if (char === '(') depth++;
                if (char === ')' && depth > 0) depth--;
                current += char;
            }
            if (current.trim()) {
                parts.push(current.trim());
            }
            return parts;
        }
        function isRoamingPreset() {
            const select = presetTypeSelect || document.getElementById('eventPresetType');
            return (select?.value === 'roaming');
        }
        function buildPlaceString() {
            const rows = document.querySelectorAll('.location-row');
            const parts = [];
            const isRoaming = isRoamingPreset();
            rows.forEach(row => {
                const provKey = row.querySelector('.location-province')?.value;
                const localitiesInput = row.querySelector('.location-localities');
                const wholeProvinceCheck = row.querySelector('.location-whole-province');
                const isWholeProvince = !!wholeProvinceCheck?.checked;
                const locs = isWholeProvince ? '' : sanitizeLocalitiesForStorage(localitiesInput?.value || '');
                const provLabel = !provKey ? '' : (provKey === 'PAÍS' ? 'País' : ((isRoaming ? COUNTRIES_LABELS[provKey] : PROVINCES_LABELS[provKey]) || titleCaseString(provKey)));
                if (isRoaming) {
                    if (provLabel) {
                        parts.push(provLabel);
                    }
                } else if (provLabel && locs) {
                    const locsCount = locs.split(',').filter(l => l.trim()).length;
                    const label = locsCount > 1 ? 'Localidades' : 'Localidad';
                    parts.push(`${provLabel} (${label}: ${locs})`);
                } else if (provLabel && isWholeProvince) {
                    parts.push(`${provLabel} (Toda la provincia)`);
                } else if (provLabel) {
                    parts.push(provLabel);
                }
            });
            const result = formatNaturalList(parts);
            document.getElementById('placeHidden').value = result;
            const preview = document.getElementById('locationPreview');
            if (preview) {
                preview.innerHTML = parts.length
                    ? parts.map(part => `<span class="location-preview-chip">${escapeHtml(part)}</span>`).join('')
                    : '';
                preview.classList.toggle('has-content', parts.length > 0);
            }
        }
        function updateRemoveButtons() {
            const rows = document.querySelectorAll('.location-row');
            rows.forEach((row, index) => {
                const btn = row.querySelector('.btn-remove-location');
                if (btn) {
                    btn.style.display = (rows.length > 1 && index === rows.length - 1) ? 'flex' : 'none';
                }
            });
        }
        function getSelectedProvinceValues(excludeIndex = null) {
            return Array.from(document.querySelectorAll('.location-row'))
                .filter(row => excludeIndex === null || row.dataset.index !== String(excludeIndex))
                .map(row => row.querySelector('.location-province')?.value || '')
                .filter(Boolean);
        }
        function buildProvinceOptions(selectedProvince = '', excludedProvinces = []) {
            const isRoaming = isRoamingPreset();
            const list = isRoaming ? COUNTRIES : PROVINCES;
            const labels = isRoaming ? COUNTRIES_LABELS : PROVINCES_LABELS;
            const placeholder = isRoaming ? '— País de destino —' : '— Provincia —';
            const canonicalSelectedProvince = isRoaming ? (selectedProvince || '').toUpperCase().trim() : canonicalizeProvinceValue(selectedProvince);
            let opts = `<option value="">${placeholder}</option>`;
            list.forEach(p => {
                if (p !== canonicalSelectedProvince && excludedProvinces.includes(p)) {
                    return;
                }
                const selected = p === canonicalSelectedProvince ? 'selected' : '';
                opts += `<option value="${p}" ${selected}>${labels[p] || titleCaseString(p)}</option>`;
            });
            return opts;
        }
        function refreshProvinceSelectOptions() {
            const rows = Array.from(document.querySelectorAll('.location-row'));
            rows.forEach(row => {
                const select = row.querySelector('.location-province');
                const picker = row.querySelector('.location-province-picker');
                if (!select) return;
                const currentValue = select.value || '';
                select.innerHTML = buildProvinceOptions(currentValue, getSelectedProvinceValues(row.dataset.index));
                select.value = currentValue;
                if (simpleSelectPickersReady) {
                    buildSimpleSelectPicker(select, picker);
                }
            });
        }
        function hasCountryLocationRow() {
            return Array.from(document.querySelectorAll('.location-row'))
                .some(row => row.querySelector('.location-province')?.value === 'PAÍS');
        }
        function normalizeRegionSelection(changedInput = null) {
            if (!countryRegionCheckbox) return;
            const hasSpecificRegions = regionCheckboxes.some(input => input.value !== countryRegionCheckbox.value && input.checked);
            if (changedInput?.value === countryRegionCheckbox.value && changedInput.checked) {
                regionCheckboxes.forEach(other => {
                    if (other !== changedInput) {
                        other.checked = false;
                    }
                });
                setLocationRowsFromPlace('PAÍS');
                return;
            }
            if (countryRegionCheckbox.checked && hasSpecificRegions) {
                countryRegionCheckbox.checked = false;
                if (hasCountryLocationRow()) {
                    setLocationRowsFromPlace('');
                }
            }
        }
        function syncCountryLocationUI() {
            if (isRoamingPreset()) {
                if (countryRegionCheckbox) {
                    countryRegionCheckbox.checked = true;
                    const countryRegionLabel = countryRegionCheckbox.closest('.checkbox-item');
                    if (countryRegionLabel) {
                        countryRegionLabel.classList.add('region-locked');
                        countryRegionLabel.classList.remove('region-locked-disabled');
                        countryRegionLabel.style.pointerEvents = '';
                        countryRegionLabel.style.cursor = 'not-allowed';
                    }
                }
                regionCheckboxes.forEach(other => {
                    if (other !== countryRegionCheckbox) {
                        other.checked = false;
                        const otherLabel = other.closest('.checkbox-item');
                        if (otherLabel) {
                            otherLabel.classList.add('region-locked-disabled');
                            otherLabel.classList.remove('region-locked');
                            otherLabel.style.pointerEvents = '';
                            otherLabel.style.cursor = 'not-allowed';
                        }
                    }
                });
                const selectedCountries = getSelectedProvinceValues();
                const hasRemainingCountries = COUNTRIES.some(country => !selectedCountries.includes(country));
                const addButton = document.getElementById('btnAddLocation');
                if (addButton) {
                    const disableAdd = !hasRemainingCountries;
                    addButton.disabled = disableAdd;
                    addButton.style.opacity = disableAdd ? '.35' : '';
                    addButton.style.pointerEvents = disableAdd ? 'none' : '';
                }
                const rows = Array.from(document.querySelectorAll('.location-row'));
                rows.forEach(row => {
                    const wholeProvinceToggle = row.querySelector('.location-whole-province-toggle');
                    const wholeProvinceCheck = row.querySelector('.location-whole-province');
                    const localitiesInput = row.querySelector('.location-localities');
                    if (wholeProvinceCheck) {
                        wholeProvinceCheck.checked = true;
                        wholeProvinceCheck.disabled = true;
                    }
                    if (wholeProvinceToggle) {
                        wholeProvinceToggle.classList.add('is-checked', 'is-disabled');
                        wholeProvinceToggle.style.cursor = 'not-allowed';
                        wholeProvinceToggle.style.display = 'none';
                    }
                    if (localitiesInput) {
                        localitiesInput.disabled = true;
                        localitiesInput.value = '';
                        localitiesInput.placeholder = '';
                        localitiesInput.style.opacity = '0.45';
                        localitiesInput.style.cursor = 'not-allowed';
                    }
                });
                refreshProvinceSelectOptions();
                buildPlaceString();
                updateRemoveButtons();
                return;
            }

            regionCheckboxes.forEach(input => {
                const label = input.closest('.checkbox-item');
                if (label) {
                    label.classList.remove('region-locked', 'region-locked-disabled');
                    label.style.pointerEvents = '';
                    label.style.opacity = '';
                    label.style.cursor = '';
                }
            });
            normalizeRegionSelection();
            let rows = Array.from(document.querySelectorAll('.location-row'));
            const countrySelected = !!countryRegionCheckbox?.checked;
            const hasCountryLocation = rows.some(row => row.querySelector('.location-province')?.value === 'PAÍS');
            if (!hasCountryLocation && countrySelected) {
                setLocationRowsFromPlace('PAÍS');
                rows = Array.from(document.querySelectorAll('.location-row'));
            }
            if (hasCountryLocation && !countrySelected) {
                setLocationRowsFromPlace('');
                rows = Array.from(document.querySelectorAll('.location-row'));
            }
            if (countrySelected && rows.length && (rows.length !== 1 || rows[0]?.querySelector('.location-province')?.value !== 'PAÍS')) {
                setLocationRowsFromPlace('PAÍS');
                rows = Array.from(document.querySelectorAll('.location-row'));
            }
            const countryMode = countrySelected && rows.some(row => row.querySelector('.location-province')?.value === 'PAÍS');
            const addButton = document.getElementById('btnAddLocation');
            const selectedProvinces = getSelectedProvinceValues();
            const hasRemainingProvinces = PROVINCES.some(province => !selectedProvinces.includes(province));
            if (addButton) {
                const disableAdd = countryMode || !hasRemainingProvinces;
                addButton.disabled = disableAdd;
                addButton.style.opacity = disableAdd ? '.35' : '';
                addButton.style.pointerEvents = disableAdd ? 'none' : '';
            }
            rows.forEach(row => {
                const localitiesInput = row.querySelector('.location-localities');
                const provinceSelect = row.querySelector('.location-province');
                const wholeProvinceCheck = row.querySelector('.location-whole-province');
                const wholeProvinceToggle = row.querySelector('.location-whole-province-toggle');
                const wholeProvinceToggleText = row.querySelector('.location-whole-province-toggle .checkbox-text');
                if (!localitiesInput || !provinceSelect) return;
                if (wholeProvinceToggleText && wholeProvinceToggleText.textContent === 'Todo el país') {
                    wholeProvinceToggleText.textContent = 'Toda la provincia';
                }
                if (countryMode) {
                    localitiesInput.value = '';
                }
                const isProvEmpty = provinceSelect.value.trim() === '';
                const isCaba = provinceSelect.value === 'CABA';
                const isPais = provinceSelect.value === 'PAÍS';
                const disableWholeProvince = isProvEmpty || isCaba || isPais;
                if (wholeProvinceCheck) {
                    if (disableWholeProvince && wholeProvinceCheck.checked) {
                        wholeProvinceCheck.checked = false;
                    }
                    wholeProvinceCheck.disabled = disableWholeProvince;
                }
                if (wholeProvinceToggle) {
                    wholeProvinceToggle.style.display = '';
                    wholeProvinceToggle.classList.toggle('is-disabled', disableWholeProvince);
                    wholeProvinceToggle.classList.toggle('is-checked', !!wholeProvinceCheck?.checked);
                    wholeProvinceToggle.style.cursor = '';
                }
                const isWholeProvince = !!wholeProvinceCheck?.checked;
                const shouldDisable = countryMode || isProvEmpty || isWholeProvince;
                localitiesInput.disabled = shouldDisable;
                localitiesInput.style.opacity = shouldDisable ? '.45' : '1';
                localitiesInput.style.cursor = shouldDisable ? 'not-allowed' : '';
                localitiesInput.placeholder = countryMode
                    ? 'No aplica'
                    : (isProvEmpty ? 'Elegí una provincia primero' : (isWholeProvince ? 'Toda la provincia' : 'Localidades separadas por coma'));
            });
            if (countryMode && countryRegionCheckbox) {
                regionCheckboxes.forEach(input => {
                    input.checked = input.value === countryRegionCheckbox.value;
                });
            }
            refreshProvinceSelectOptions();
            buildPlaceString();
            updateRemoveButtons();
        }
        function bindLocationRow(row) {
            row.querySelector('.btn-remove-location').addEventListener('click', () => {
                const provinceSelect = row.querySelector('.location-province');
                if (provinceSelect) {
                    simpleSelectPickerRegistry.delete(provinceSelect);
                }
                row.style.opacity = '0';
                row.style.transform = 'translateX(20px)';
                setTimeout(() => {
                    row.remove();
                    buildPlaceString();
                    syncCountryLocationUI();
                }, 200);
            });
            row.querySelector('.location-province').addEventListener('change', function () {
                if (this.value === 'PAÍS') {
                    if (countryRegionCheckbox) {
                        regionCheckboxes.forEach(input => {
                            input.checked = input === countryRegionCheckbox;
                        });
                    }
                    setLocationRowsFromPlace('PAÍS');
                    syncCountryLocationUI();
                    return;
                }
                if (!isRoamingPreset() && countryRegionCheckbox?.checked) {
                    countryRegionCheckbox.checked = false;
                }
                buildPlaceString();
                syncCountryLocationUI();
            });
            const wholeProvinceCheck = row.querySelector('.location-whole-province');
            const wholeProvinceToggle = row.querySelector('.location-whole-province-toggle');
            if (wholeProvinceToggle) {
                wholeProvinceToggle.addEventListener('click', function (e) {
                    if (isRoamingPreset() || this.classList.contains('is-disabled')) {
                        e.preventDefault();
                        return false;
                    }
                });
            }
            if (wholeProvinceCheck) {
                wholeProvinceCheck.addEventListener('change', function (e) {
                    if (isRoamingPreset()) {
                        this.checked = true;
                        e.preventDefault();
                        return;
                    }
                    const localitiesInput = row.querySelector('.location-localities');
                    const labelWrap = row.querySelector('.lblTodaProvincia');
                    const isRoaming = isRoamingPreset();
                    if (this.checked && localitiesInput) {
                        localitiesInput.value = '';
                        localitiesInput.placeholder = isRoaming ? 'Todo el país' : 'Toda la provincia';
                    } else if (localitiesInput) {
                        const provinceSelect = row.querySelector('.location-province');
                        const isProvEmpty = !provinceSelect || provinceSelect.value.trim() === '';
                        localitiesInput.placeholder = isProvEmpty ? (isRoaming ? 'Elegí un país primero' : 'Elegí una provincia primero') : (isRoaming ? 'Ciudades separadas por coma' : 'Localidades separadas por coma');
                    }
                    if (labelWrap) {
                        labelWrap.classList.toggle('is-checked', this.checked);
                    }
                    syncCountryLocationUI();
                    buildPlaceString();
                });
            }
            row.querySelector('.location-localities').addEventListener('input', function () {
                if (wholeProvinceCheck?.checked) {
                    return;
                }
                buildPlaceString();
            });
            row.querySelector('.location-localities').addEventListener('blur', function () {
                if (wholeProvinceCheck?.checked) {
                    this.value = '';
                    return;
                }
                this.value = normalizeLocalitiesInputValue(this.value);
                buildPlaceString();
            });
        }
        function createLocationRow(selectedProvince = '', localities = '') {
            const row = document.createElement('div');
            row.className = 'location-row';
            row.dataset.index = locationRowCount++;
            const isRoaming = isRoamingPreset();
            const wholeLabel = isRoaming ? 'Todo el país' : 'Toda la provincia';
            const locPlaceholder = isRoaming ? '' : 'Localidades separadas por coma';
            row.innerHTML = `
                <div class="location-province-control">
                    <select class="field-select native-picker-select location-province" data-index="${row.dataset.index}" aria-hidden="true" tabindex="-1">${buildProvinceOptions(selectedProvince, getSelectedProvinceValues())}</select>
                    <div class="preset-picker location-province-picker"></div>
                </div>
                <div class="location-localities-wrap">
                    <input type="text" class="field-input location-localities" data-index="${row.dataset.index}" placeholder="${locPlaceholder}">
                    <label class="lblTodaProvincia location-whole-province-toggle" ${isRoaming ? 'style="display:none"' : ''}>
                        <input type="checkbox" class="location-whole-province">
                        <span class="checkbox-box"><i class="fas fa-check"></i></span>
                        <span class="checkbox-text">${wholeLabel}</span>
                    </label>
                </div>
                <button type="button" class="btn-remove-location" title="Quitar"><i class="fas fa-minus"></i></button>
            `;
            const localitiesInput = row.querySelector('.location-localities');
            const wholeProvinceCheck = row.querySelector('.location-whole-province');
            const wholeProvinceToggle = row.querySelector('.location-whole-province-toggle');
            localitiesInput.value = normalizeLocalitiesInputValue(localities);
            if (isRoaming) {
                wholeProvinceCheck.checked = true;
                wholeProvinceCheck.disabled = true;
                if (wholeProvinceToggle) {
                    wholeProvinceToggle.classList.add('is-checked', 'is-disabled');
                    wholeProvinceToggle.style.cursor = 'not-allowed';
                    wholeProvinceToggle.style.display = 'none';
                }
                localitiesInput.disabled = true;
                localitiesInput.value = '';
                localitiesInput.placeholder = '';
                localitiesInput.style.opacity = '0.45';
                localitiesInput.style.cursor = 'not-allowed';
            } else if (!localitiesInput.value.trim() && selectedProvince && selectedProvince !== 'CABA' && selectedProvince !== 'PAÍS') {
                wholeProvinceCheck.checked = true;
                const labelWrap = row.querySelector('.lblTodaProvincia');
                if (labelWrap) {
                    labelWrap.classList.add('is-checked');
                }
            }
            bindLocationRow(row);
            if (simpleSelectPickersReady) {
                buildSimpleSelectPicker(row.querySelector('.location-province'), row.querySelector('.location-province-picker'));
            }
            return row;
        }
        function setLocationRowsFromPlace(placeValue = '') {
            const container = document.getElementById('locationRows');
            if (!container) return;
            container.innerHTML = '';
            locationRowCount = 0;
            const isRoaming = isRoamingPreset();
            const normalizedPlace = (placeValue || '').trim();
            if (normalizedPlace) {
                const parts = splitTopLevelPlaceParts(normalizedPlace);
                parts.forEach(part => {
                    const cleanPart = String(part || '').trim();
                    if (!cleanPart) return;
                    let provinceChunk = cleanPart;
                    let parenChunk = '';
                    const parenStart = cleanPart.indexOf('(');
                    if (parenStart >= 0) {
                        provinceChunk = cleanPart.slice(0, parenStart).trim();
                        const parenEnd = cleanPart.lastIndexOf(')');
                        parenChunk = (parenEnd > parenStart ? cleanPart.slice(parenStart + 1, parenEnd) : cleanPart.slice(parenStart + 1)).trim();
                    }
                    const provRaw = isRoaming ? (provinceChunk || '').toUpperCase().trim() : canonicalizeProvinceValue(provinceChunk);
                    const validList = isRoaming ? COUNTRIES : PROVINCES;
                    if (!provRaw || !validList.includes(provRaw)) return;
                    const parenWithoutLabel = parenChunk.replace(/^\s*(?:LOCALIDAD(?:ES)?|CIUDAD(?:ES)?)\s*:\s*/i, '').trim();
                    const isTodaProvincia = /^toda?\s+la\s+provincia\.?$/i.test(parenWithoutLabel) || /^todo\s+el\s+pa[ií]s\.?$/i.test(parenWithoutLabel);
                    const locsRaw = isTodaProvincia || !parenWithoutLabel
                        ? ''
                        : normalizeLocalitiesInputValue(parenWithoutLabel);
                    container.appendChild(createLocationRow(provRaw, locsRaw));
                });
            }
            if (!container.children.length) {
                container.appendChild(createLocationRow());
            }
            buildPlaceString();
            updateRemoveButtons();
        }
        function addLocationRow() {
            if (!isRoamingPreset() && document.querySelector('.location-province')?.value === 'PAÍS') {
                return;
            }
            const container = document.getElementById('locationRows');
            container.appendChild(createLocationRow());
            updateRemoveButtons();
            syncCountryLocationUI();
        }
        const btnAddLoc = document.getElementById('btnAddLocation');
        if (btnAddLoc) btnAddLoc.addEventListener('click', addLocationRow);
        regionCheckboxes.forEach(input => {
            const label = input.closest('.checkbox-item');
            if (label) {
                label.addEventListener('click', function (e) {
                    if (isRoamingPreset()) {
                        e.preventDefault();
                        return false;
                    }
                });
            }
            input.addEventListener('click', function (e) {
                if (isRoamingPreset()) {
                    e.preventDefault();
                    return false;
                }
            });
            input.addEventListener('change', function () {
                if (isRoamingPreset()) {
                    if (this.value === '45') {
                        this.checked = true;
                    } else {
                        this.checked = false;
                    }
                    return;
                }
                if (this.value === '45' && this.checked) {
                    normalizeRegionSelection(this);
                    syncCountryLocationUI();
                    return;
                }
                if (this.value === '45' && !this.checked) {
                    if (hasCountryLocationRow()) {
                        setLocationRowsFromPlace('');
                    }
                    syncCountryLocationUI();
                    return;
                }
                if (this.value !== '45' && this.checked && countryRegionCheckbox?.checked) {
                    normalizeRegionSelection(this);
                }
                syncCountryLocationUI();
            });
        });
        // Cargar ubicaciones guardadas (Modo edición o validación fallida)
        syncCountryLocationUI();
        // Net Element móvil (2G, 3G, 4G, 5G)
        const netElementHidden = document.getElementById('netElementHidden');
        const netElementManualInput = document.getElementById('netElementManualInput');
        const netElementFieldIcon = document.getElementById('netElementFieldIcon');
        const netElementFieldText = document.getElementById('netElementFieldText');
        const netChecks = document.querySelectorAll('.net-element-check');
        const tuentiPrefixCheck = document.getElementById('chkTuentiProduct');
        const tuentiPrefixWrap = document.getElementById('lblTuentiProduct');
        const tuentiContainer = document.getElementById('tuentiContainer');
        const productCustom = document.getElementById('productCustom');
        let inferredPresetKey = '';
        const productRichEditor = document.getElementById('productRichEditor');
        const productRichToolbar = document.getElementById('productRichToolbar');
        const productBoldBtn = document.getElementById('productBoldBtn');
        let productRichToolbarFrame = null;
        let productNormalizationTimer = null;
        if (productRichToolbar && productRichToolbar.parentElement !== document.body) {
            document.body.appendChild(productRichToolbar);
        }

        function resizeAutoField(el) {
            if (el === productCustom && productRichEditor) {
                productRichEditor.style.height = 'auto';
                const computedMin = parseFloat(window.getComputedStyle(productRichEditor).minHeight);
                const minHeight = !isNaN(computedMin) && computedMin > 0 ? computedMin : 45;
                const targetHeight = Math.max(productRichEditor.scrollHeight, minHeight);
                productRichEditor.style.height = targetHeight + 'px';
                productRichEditor.classList.remove('overflowing');
                return;
            }

            if (!el || !el.classList || !el.classList.contains('field-textarea-auto')) return;
            el.style.height = 'auto';
            const computedMinEl = parseFloat(window.getComputedStyle(el).minHeight);
            const minHeightEl = !isNaN(computedMinEl) && computedMinEl > 0 ? computedMinEl : 45;
            const targetHeightEl = Math.max(el.scrollHeight, minHeightEl);
            el.style.height = Math.min(targetHeightEl, 360) + 'px';
            if (el.scrollHeight > 360) el.classList.add('overflowing');
            else el.classList.remove('overflowing');
        }
        function protectRichTextMarkup(value) {
            return String(value ?? '')
                .replace(/<\s*b\s*>/gi, '__RT_B_OPEN__')
                .replace(/<\s*\/\s*b\s*>/gi, '__RT_B_CLOSE__')
                .replace(/<\s*strong\s*>/gi, '__RT_STRONG_OPEN__')
                .replace(/<\s*\/\s*strong\s*>/gi, '__RT_STRONG_CLOSE__')
                .replace(/<\s*br\s*\/?\s*>/gi, '__RT_BR__');
        }
        function restoreRichTextMarkup(value) {
            return String(value ?? '')
                .replace(/__RT_B_OPEN__/g, '<b>')
                .replace(/__RT_B_CLOSE__/g, '</b>')
                .replace(/__RT_STRONG_OPEN__/g, '<strong>')
                .replace(/__RT_STRONG_CLOSE__/g, '</strong>')
                .replace(/__RT_BR__/g, '<br>');
        }
        function decodeHtmlEntities(value) {
            const decoder = document.createElement('div');
            let decoded = String(value ?? '');
            for (let i = 0; i < 6; i++) {
                decoder.innerHTML = protectRichTextMarkup(decoded);
                const next = restoreRichTextMarkup(decoder.textContent || '');
                if (next === decoded) {
                    break;
                }
                decoded = next;
            }
            return restoreRichTextMarkup(decoded);
        }
        function escapeHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }
        function sanitizeRichTextNodes(nodes) {
            let html = '';
            nodes.forEach(node => {
                if (node.nodeType === Node.TEXT_NODE) {
                    html += escapeHtml((node.textContent || '').replace(/\r\n?/g, '\n')).replace(/\n/g, '<br>');
                    return;
                }
                if (node.nodeType !== Node.ELEMENT_NODE) {
                    return;
                }
                const tag = node.tagName.toLowerCase();
                const inner = sanitizeRichTextNodes(Array.from(node.childNodes));
                if (tag === 'br') {
                    html += '<br>';
                    return;
                }
                if (tag === 'b' || tag === 'strong') {
                    if (inner.trim() !== '') {
                        html += `<b>${inner}</b>`;
                    }
                    return;
                }
                if (tag === 'div' || tag === 'p') {
                    if (inner !== '') {
                        html += inner;
                    }
                    html += '<br>';
                    return;
                }
                html += inner;
            });
            return html;
        }
        function cleanupRichTextHtml(html) {
            return String(html || '')
                .replace(/<b>(?:\s|&nbsp;|<br>)*<\/b>/gi, '')
                .replace(/(?:<br>\s*){3,}/gi, '<br><br>')
                .replace(/^(?:<br>\s*)+|(?:<br>\s*)+$/gi, '');
        }
        function wrapAutomaticProductBold(textNode) {
            const text = textNode?.textContent || '';
            const regex = new RegExp(PRODUCT_AUTO_BOLD_PATTERN, 'gi');
            let lastIndex = 0;
            let match = null;
            let hasMatch = false;
            const fragment = document.createDocumentFragment();
            while ((match = regex.exec(text)) !== null) {
                hasMatch = true;
                if (match.index > lastIndex) {
                    fragment.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
                }
                const bold = document.createElement('b');
                bold.textContent = match[0];
                fragment.appendChild(bold);
                lastIndex = regex.lastIndex;
            }
            if (!hasMatch) {
                return null;
            }
            if (lastIndex < text.length) {
                fragment.appendChild(document.createTextNode(text.slice(lastIndex)));
            }
            return fragment;
        }
        function applyAutomaticProductBold(html) {
            const container = document.createElement('div');
            container.innerHTML = html;
            const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT);
            const textNodes = [];
            let currentNode = walker.nextNode();
            while (currentNode) {
                textNodes.push(currentNode);
                currentNode = walker.nextNode();
            }
            textNodes.forEach(textNode => {
                if (!textNode.textContent?.trim()) return;
                if (textNode.parentElement?.closest('b, strong')) return;
                const wrapped = wrapAutomaticProductBold(textNode);
                if (wrapped) {
                    textNode.replaceWith(wrapped);
                }
            });
            return cleanupRichTextHtml(sanitizeRichTextNodes(Array.from(container.childNodes)));
        }
        function normalizeRichTextHtml(value) {
            const decoded = decodeHtmlEntities(String(value ?? ''));
            const container = document.createElement('div');
            container.innerHTML = decoded;
            const sanitized = cleanupRichTextHtml(sanitizeRichTextNodes(Array.from(container.childNodes)));
            return applyAutomaticProductBold(sanitized);
        }
        function getRichTextPlainText(value) {
            const container = document.createElement('div');
            container.innerHTML = normalizeRichTextHtml(value);
            return (container.textContent || '').replace(/\u00a0/g, ' ').trim();
        }
        function updateProductRichPlaceholder() {
            if (!productRichEditor) return;
            const hasContent = ((productRichEditor.textContent || '').replace(/\u00a0/g, ' ').trim() !== '');
            productRichEditor.classList.toggle('is-empty', !hasContent);
        }
        function syncProductTextareaDraftFromEditor() {
            if (!productCustom || !productRichEditor) return;
            productCustom.value = productRichEditor.innerHTML;
            updateProductRichPlaceholder();
            resizeAutoField(productCustom);
        }
        function clearQueuedProductNormalization() {
            if (productNormalizationTimer !== null) {
                clearTimeout(productNormalizationTimer);
                productNormalizationTimer = null;
            }
        }
        function queueProductNormalization() {
            clearQueuedProductNormalization();
            productNormalizationTimer = setTimeout(() => {
                productNormalizationTimer = null;
                syncProductTextareaFromEditor(false, true);
            }, 160);
        }
        function captureEditorSelectionOffsets(editor) {
            const selection = window.getSelection();
            if (!editor || !selection || selection.rangeCount === 0) {
                return null;
            }
            const range = selection.getRangeAt(0);
            if (!editor.contains(range.startContainer) || !editor.contains(range.endContainer)) {
                return null;
            }
            const startRange = range.cloneRange();
            startRange.selectNodeContents(editor);
            startRange.setEnd(range.startContainer, range.startOffset);
            const endRange = range.cloneRange();
            endRange.selectNodeContents(editor);
            endRange.setEnd(range.endContainer, range.endOffset);
            return {
                start: startRange.toString().length,
                end: endRange.toString().length,
            };
        }
        function restoreEditorSelectionOffsets(editor, offsets) {
            if (!editor || !offsets) return;
            const selection = window.getSelection();
            if (!selection) return;
            const range = document.createRange();
            const nodeStack = [editor];
            let charIndex = 0;
            let startNode = null;
            let endNode = null;
            let startOffset = 0;
            let endOffset = 0;
            while (nodeStack.length) {
                const node = nodeStack.pop();
                if (node.nodeType === Node.TEXT_NODE) {
                    const textLength = node.textContent.length;
                    const nextIndex = charIndex + textLength;
                    if (startNode === null && offsets.start >= charIndex && offsets.start <= nextIndex) {
                        startNode = node;
                        startOffset = offsets.start - charIndex;
                    }
                    if (offsets.end >= charIndex && offsets.end <= nextIndex) {
                        endNode = node;
                        endOffset = offsets.end - charIndex;
                        break;
                    }
                    charIndex = nextIndex;
                    continue;
                }
                for (let i = node.childNodes.length - 1; i >= 0; i--) {
                    nodeStack.push(node.childNodes[i]);
                }
            }
            if (!startNode) {
                range.selectNodeContents(editor);
                range.collapse(false);
            } else {
                range.setStart(startNode, startOffset);
                range.setEnd(endNode || startNode, endNode ? endOffset : startOffset);
            }
            selection.removeAllRanges();
            selection.addRange(range);
        }
        function syncProductTextareaFromEditor(normalizeEditor = false, preserveSelection = false) {
            if (!productCustom || !productRichEditor) {
                return productCustom?.value || '';
            }
            clearQueuedProductNormalization();
            const normalized = normalizeRichTextHtml(productRichEditor.innerHTML);
            productCustom.value = normalized;
            if (normalizeEditor || (preserveSelection && productRichEditor.innerHTML !== normalized)) {
                const savedSelection = preserveSelection ? captureEditorSelectionOffsets(productRichEditor) : null;
                productRichEditor.innerHTML = normalized;
                if (savedSelection) {
                    restoreEditorSelectionOffsets(productRichEditor, savedSelection);
                }
            }
            updateProductRichPlaceholder();
            resizeAutoField(productCustom);
            return normalized;
        }
        window.syncProductTextareaFromEditor = syncProductTextareaFromEditor;
        function setProductFieldValue(value) {
            if (!productCustom || !productRichEditor) return;
            const normalized = normalizeRichTextHtml(value);
            productRichEditor.innerHTML = normalized;
            productCustom.value = normalized;
            updateProductRichPlaceholder();
            resizeAutoField(productCustom);
        }
        function getPresetBadgeIconClass(presetKey = '') {
            return PRESET_BADGE_ICONS[presetKey] || 'fa-microchip';
        }
        function renderNetElementPresetValue(presetKey = '', preset = null) {
            if (!netElementPresetValue || !preset?.netElement) return;
            netElementPresetValue.innerHTML = `
                <i class="fas ${getPresetBadgeIconClass(presetKey)}" aria-hidden="true"></i>
                <span>${escapeHtml(preset.netElement)}</span>
            `;
        }
        function normalizeComparableText(value = '') {
            return String(value || '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/\s+/g, ' ')
                .trim()
                .toUpperCase();
        }
        function getActivePlataformasContainer() {
            const editContainer = document.getElementById('plataformasEditMulti');
            if (editContainer && editContainer.offsetParent !== null) {
                return editContainer;
            }
            return document.getElementById('presetFallaMulti');
        }
        function getCheckedPlataformasCount() {
            const activeContainer = getActivePlataformasContainer();
            if (!activeContainer) {
                return 0;
            }
            return activeContainer.querySelectorAll('.preset-falla-multi-check:checked').length;
        }
        function inferPresetKeyFromNetElement(netElement = '') {
            const normalizedNetElement = String(netElement || '').trim();
            if (!normalizedNetElement) return '';
            const comparableNetElement = normalizeComparableText(normalizedNetElement);
            const parsedValues = parseNetElementValues(normalizedNetElement);
            if (parsedValues.length && parsedValues.every(value => MOBILE_NET_ELEMENT_SET.has(value))) {
                return 'rbs';
            }
            if (['PLATAFORMA EXTERNA', 'PLATAFORMAS EXTERNAS'].includes(comparableNetElement)) {
                return 'tv_plataformas';
            }
            const matchedPreset = Object.entries(EVENT_PRESETS).find(([key, preset]) => (
                key !== 'rbs'
                && normalizeComparableText(String(preset.netElement || '')) === comparableNetElement
            ));
            return matchedPreset ? matchedPreset[0] : '';
        }
        function getResolvedPresetKey() {
            return presetTypeSelect?.value
                || inferPresetKeyFromNetElement(netElementHidden?.value || '')
                || inferredPresetKey
                || '';
        }
        function getNetElementFieldMeta(presetKey = '') {
            const preset = EVENT_PRESETS[presetKey];
            if (!preset) {
                return NET_ELEMENT_FIELD_META.default;
            }
            if (preset.type === 'plataformas') {
                const multiChecks = getCheckedPlataformasCount();
                const currentNetElementKey = normalizeComparableText(netElementHidden?.value || '');
                const isPlural = multiChecks > 1 || (multiChecks === 0 && currentNetElementKey === 'PLATAFORMAS EXTERNAS');
                return {
                    label: isPlural ? 'Plataformas' : 'Plataforma',
                    icon: 'fa-puzzle-piece'
                };
            }
            return NET_ELEMENT_FIELD_META.element;
        }
        function updateNetElementFieldPresentation(presetKey = '') {
            const meta = getNetElementFieldMeta(presetKey);
            if (netElementFieldIcon) {
                netElementFieldIcon.className = `fas ${meta.icon}`;
            }
            if (netElementFieldText) {
                netElementFieldText.textContent = meta.label;
            }
        }
        function applyNetElementPresetPresentation(presetKey = '') {
            const preset = EVENT_PRESETS[presetKey];
            const isRbs = presetKey === 'rbs';
            const isCustom = preset?.type === 'custom';
            const isPresetWithBadge = !!preset && !isRbs && !isCustom;
            updateNetElementFieldPresentation(presetKey);
            if (netElementPresetDisplay) {
                netElementPresetDisplay.classList.toggle('is-platforms-preset', presetKey === 'tv_plataformas');
            }
            showSection(netElementManualInput, isCustom);
            if (netElementManualInput) {
                netElementManualInput.disabled = !isCustom;
            }
            showSection(netElementPills, !isPresetWithBadge && !isCustom);
            showSection(netElementPresetDisplay, isPresetWithBadge);
            if (isPresetWithBadge) {
                renderNetElementPresetValue(presetKey, preset);
            }
        }
        function isSelectionInsideProductEditor() {
            if (!productRichEditor) return false;
            const selection = window.getSelection();
            if (!selection || selection.rangeCount === 0) {
                return false;
            }
            return productRichEditor.contains(selection.anchorNode) && productRichEditor.contains(selection.focusNode);
        }
        function hideProductRichToolbar() {
            if (!productRichToolbar) return;
            productRichToolbar.classList.remove('is-visible', 'is-below');
        }
        function scheduleProductRichToolbarUpdate() {
            if (productRichToolbarFrame !== null) {
                cancelAnimationFrame(productRichToolbarFrame);
            }
            productRichToolbarFrame = requestAnimationFrame(() => {
                productRichToolbarFrame = requestAnimationFrame(() => {
                    productRichToolbarFrame = null;
                    updateProductRichToolbar();
                });
            });
        }
        function updateProductRichToolbar() {
            if (!productRichToolbar || !productRichEditor) return;
            const selection = window.getSelection();
            const hasSelection = !!selection
                && !selection.isCollapsed
                && selection.rangeCount > 0
                && isSelectionInsideProductEditor();
            if (!hasSelection) {
                hideProductRichToolbar();
                return;
            }
            const range = selection.getRangeAt(0);
            let rect = range.getBoundingClientRect();
            if ((!rect || (!rect.width && !rect.height)) && range.getClientRects().length) {
                rect = range.getClientRects()[0];
            }
            if (!rect || (!rect.width && !rect.height)) {
                hideProductRichToolbar();
                return;
            }
            const toolbarWidth = productRichToolbar.offsetWidth || 42;
            const toolbarHeight = productRichToolbar.offsetHeight || 42;
            const viewportPadding = 12;
            const gap = 12;
            const scrollX = window.scrollX || window.pageXOffset || 0;
            const scrollY = window.scrollY || window.pageYOffset || 0;
            let left = rect.left + scrollX + (rect.width / 2);
            left = Math.max(
                scrollX + viewportPadding + (toolbarWidth / 2),
                Math.min(scrollX + window.innerWidth - viewportPadding - (toolbarWidth / 2), left)
            );
            let top = rect.top + scrollY - gap;
            const shouldPlaceBelow = (rect.top - toolbarHeight - gap) < viewportPadding;
            if (shouldPlaceBelow) {
                top = Math.min(scrollY + window.innerHeight - viewportPadding - toolbarHeight, rect.bottom + scrollY + gap);
            } else {
                top = Math.max(scrollY + viewportPadding + toolbarHeight, top);
            }
            productRichToolbar.style.left = `${Math.round(left)}px`;
            productRichToolbar.style.top = `${Math.round(top)}px`;
            productRichToolbar.classList.toggle('is-below', shouldPlaceBelow);
            productRichToolbar.classList.add('is-visible');
        }
        if (productCustom && productRichEditor) {
            productCustom.required = false;
            setProductFieldValue(productCustom.value);
            productRichEditor.addEventListener('input', () => {
                syncProductTextareaDraftFromEditor();
                queueProductNormalization();
            });
            productRichEditor.addEventListener('focus', () => {
                updateProductRichPlaceholder();
                scheduleProductRichToolbarUpdate();
            });
            productRichEditor.addEventListener('paste', event => {
                event.preventDefault();
                const clipboard = event.clipboardData || window.clipboardData;
                const html = clipboard?.getData('text/html') || '';
                const text = clipboard?.getData('text/plain') || '';
                const content = normalizeRichTextHtml(html || text);
                document.execCommand('insertHTML', false, content || escapeHtml(decodeHtmlEntities(text)));
                syncProductTextareaFromEditor(false, true);
                scheduleProductRichToolbarUpdate();
            });
            productRichEditor.addEventListener('blur', () => {
                syncProductTextareaFromEditor(true);
                setTimeout(hideProductRichToolbar, 120);
            });
            productRichEditor.addEventListener('keyup', scheduleProductRichToolbarUpdate);
            productRichEditor.addEventListener('mouseup', scheduleProductRichToolbarUpdate);
            productRichEditor.addEventListener('keydown', event => {
                if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'b') {
                    event.preventDefault();
                    document.execCommand('bold');
                    syncProductTextareaFromEditor(false, true);
                    scheduleProductRichToolbarUpdate();
                }
            });
            productBoldBtn?.addEventListener('mousedown', event => event.preventDefault());
            productBoldBtn?.addEventListener('click', () => {
                productRichEditor.focus();
                document.execCommand('bold');
                syncProductTextareaFromEditor(false, true);
                scheduleProductRichToolbarUpdate();
            });
            document.addEventListener('selectionchange', scheduleProductRichToolbarUpdate);
            window.addEventListener('scroll', scheduleProductRichToolbarUpdate, true);
            window.addEventListener('resize', scheduleProductRichToolbarUpdate);
        }
        function parseNetElementValues(value) {
            return (value || '')
                .split(/\s*(?:,|\/|\by\b)\s*/i)
                .map(v => v.trim())
                .filter(Boolean);
        }
        function formatNetElementValue(values = []) {
            return values
                .map(value => String(value || '').trim())
                .filter(Boolean)
                .join(' / ');
        }
        function formatNetElementNaturalValue(values = []) {
            return formatNaturalList(
                values
                    .map(value => String(value || '').trim())
                    .filter(Boolean)
            );
        }
        function formatNetElementValueForProduct(values = []) {
            return formatNetElementValue(values);
        }
        function isTuentiPrefixActive() {
            return !!tuentiPrefixCheck?.checked;
        }
        function getSelectedPublishingGroup() {
            const radio = document.querySelector('input[name="publishing_group_choice"]:checked');
            if (radio) return radio.value;
            const hidden = document.querySelector('input[name="publishing_group_choice"][type="hidden"]');
            if (hidden) return hidden.value;
            return '{{ ($grupo ?? "gdi") === "mit" ? "mit" : "gdi" }}';
        }
        function getPublishingGroupLabel() {
            return '<b>Service Desk Redes (MIT)</b>';
        }
        function getAutomaticMobileServices(selectedNets = null) {
            const nets = selectedNets || getSelectedMobileNetElements();
            if (!nets.length) return [];
            const services = ['VOZ', 'DATOS', 'SMS', 'MMS'];
            if (nets.includes('4G') || nets.includes('5G')) {
                services.push('VoLTE');
            }
            return services;
        }
        function getSelectedProductServices() {
            return Array.from(document.querySelectorAll('.product-service-check:checked')).map(c => c.value);
        }
        function buildConfiguredProductValue(selectedNetElements = null, baseProduct = null) {
            const activePresetKey = getResolvedPresetKey();
            const groupLabel = getPublishingGroupLabel();

            const extraServices = getSelectedProductServices();

            let middle = '';
            if (activePresetKey === 'rbs') {
                const selectedNets = selectedNetElements || getSelectedMobileNetElements();
                const techStr = formatNetElementValueForProduct(selectedNets);
                let allServices = [];
                if (typeof isPerformanceFallaSelected === 'function' && isPerformanceFallaSelected()) {
                    allServices = ['VOZ', 'DATOS', 'SMS', 'MMS', 'VoLTE', 'M2M', ...extraServices];
                } else {
                    const autoServices = getAutomaticMobileServices(selectedNets);
                    allServices = [...autoServices, ...extraServices];
                }
                const servicesFormatted = allServices.length > 0 ? `(${allServices.join(' - ')})` : '';

                if (techStr && servicesFormatted) {
                    middle = `${techStr} ${servicesFormatted}`;
                } else if (techStr) {
                    middle = techStr;
                } else {
                    middle = servicesFormatted;
                }
            } else if (activePresetKey === 'roaming') {
                const roamingBase = ['VOZ', 'DATOS', 'SMS', 'MMS', 'VoLTE', 'M2M'];
                const allServices = [...roamingBase, ...extraServices];
                const servicesFormatted = allServices.length > 0 ? `(${allServices.join(' - ')})` : '';
                middle = servicesFormatted ? `Roaming internacional ${servicesFormatted}` : 'Roaming internacional';
            } else if (baseProduct) {
                middle = baseProduct;
            } else {
                const preset = EVENT_PRESETS[activePresetKey];
                const idx = parseInt(presetFallaSelect?.value, 10);
                middle = (!isNaN(idx) && preset?.fallas?.[idx]?.producto) ? preset.fallas[idx].producto : (preset?.netElement || '');
            }

            return middle ? `${groupLabel}<br>${middle}` : groupLabel;
        }
        function updateConfiguredProduct() {
            if (!IS_MIT_MODE) return;
            const activePresetKey = getResolvedPresetKey();
            if (activePresetKey === 'rbs') {
                applyRbsProduct();
            } else if (activePresetKey) {
                setProductFieldValue(buildConfiguredProductValue());
            }
        }
        function isTuentiPrefixActive() {
            return !IS_MIT_MODE && !!tuentiPrefixCheck?.checked;
        }
        function syncTuentiPrefixUI() {
            if (IS_MIT_MODE || !tuentiPrefixWrap || !tuentiPrefixCheck) return;
            const box = document.getElementById('boxTuentiProduct');
            const txt = document.getElementById('txtTuentiProduct');

            if (tuentiContainer) {
                tuentiContainer.style.display = getResolvedPresetKey() === 'rbs' ? 'flex' : 'none';
            }
            tuentiPrefixWrap.classList.toggle('is-checked', !!tuentiPrefixCheck.checked);
            if (box) {
                if (tuentiPrefixCheck.checked) {
                    box.style.background = 'var(--accent-violet, #a855f7)';
                    box.style.borderColor = 'var(--accent-violet, #a855f7)';
                    box.style.color = '#fff';
                    tuentiPrefixWrap.style.background = 'rgba(168, 85, 247, 0.1)';
                    tuentiPrefixWrap.style.borderColor = 'var(--accent-violet, #a855f7)';
                    if (txt) txt.style.color = 'var(--accent-violet, #a855f7)';
                } else {
                    box.style.background = 'transparent';
                    box.style.borderColor = 'var(--text-muted, #6c757d)';
                    box.style.color = 'transparent';
                    tuentiPrefixWrap.style.background = 'rgba(255,255,255,0.03)';
                    tuentiPrefixWrap.style.borderColor = 'var(--glass-border, rgba(255,255,255,0.1))';
                    if (txt) txt.style.color = 'var(--text-muted, #6c757d)';
                }
            }
        }
        function syncMitServicesChecksVisibility() {
            const checksContainer = document.querySelector('.mit-services-checks-container');
            if (!checksContainer) return;
            const activePresetKey = getResolvedPresetKey();
            const show = IS_MIT_MODE && activePresetKey === 'rbs';
            checksContainer.style.display = show ? 'flex' : 'none';
        }
        function stripTuentiPrefix(value = '') {
            return String(value || '').replace(/^tuenti\s*-\s*/i, '').trim();
        }
        function buildRbsProductValue(selectedValues = [], baseProduct = '', includeTuenti = false) {
            if (IS_MIT_MODE) {
                return buildConfiguredProductValue(selectedValues, baseProduct);
            }
            const prefix = formatNetElementValueForProduct(selectedValues);
            const normalizedBaseProduct = String(baseProduct || '').trim();
            let productValue = '';
            if (!prefix) {
                productValue = normalizedBaseProduct;
            } else if (!normalizedBaseProduct) {
                productValue = prefix;
            } else {
                const separator = normalizedBaseProduct.startsWith('(') ? ' ' : ' - ';
                productValue = `${prefix}${separator}${normalizedBaseProduct}`;
            }
            if (includeTuenti && productValue) {
                return `<b>Tuenti</b> - ${productValue}`;
            }
            return productValue;
        }
        function syncExistingRbsProductDisplay(selectedValues = []) {
            if (!productCustom || !selectedValues.length || IS_MIT_MODE) {
                return;
            }
            const parser = document.createElement('div');
            parser.innerHTML = decodeHtmlEntities(productCustom.value || '');
            let plainText = String(parser.textContent || '').replace(/\s+/g, ' ').trim();
            const hasTuentiPrefix = /^tuenti\s*-\s*/i.test(plainText);
            plainText = stripTuentiPrefix(plainText);
            if (tuentiPrefixCheck) {
                tuentiPrefixCheck.checked = hasTuentiPrefix;
            }
            syncTuentiPrefixUI();
            const prefixText = formatNetElementValueForProduct(selectedValues);
            let baseProduct = '';
            if (plainText.startsWith(`${prefixText} - `)) {
                baseProduct = plainText.slice(prefixText.length + 3).trim();
            } else if (plainText.startsWith(`${prefixText} (`)) {
                baseProduct = plainText.slice(prefixText.length + 1).trim();
            } else {
                return;
            }
            const normalizedBaseProduct = normalizeRbsBaseProduct(baseProduct || getCurrentRbsBaseProduct());
            setProductFieldValue(buildRbsProductValue(selectedValues, normalizedBaseProduct, isTuentiPrefixActive()));
        }
        function getSelectedNetElements() {
            return Array.from(netChecks)
                .filter(c => c.checked)
                .map(c => c.value);
        }
        function getSelectedMobileNetElements() {
            return getSelectedNetElements().filter(value => ['2G', '3G', '4G', '5G'].includes(value));
        }
        function buildRbsSymptom() {
            const mobileSelected = getSelectedMobileNetElements();
            if (!mobileSelected.length) {
                return '';
            }
            const mobileServices = ['voz', 'datos', 'SMS', 'MMS'];
            if (mobileSelected.includes('4G') || mobileSelected.includes('5G')) {
                mobileServices.push('VoLTE');
            }
            const servicesLabel = formatNaturalList(mobileServices);
            const mobileLabel = formatNetElementNaturalValue(mobileSelected);
            const operatorText = (!IS_MIT_MODE && isTuentiPrefixActive()) ? ' en la operadora Tuenti' : '';
            let symptom = `Se verifican inconvenientes en telefonía móvil${operatorText} para tráfico de ${servicesLabel} en ${mobileLabel}.`;

            return symptom;
        }

        function normalizeRbsBaseProduct(baseProduct) {
            const selected = getSelectedMobileNetElements();
            const shouldAddVolte = selected.includes('4G') || selected.includes('5G');

            const normalizedBaseProduct = String(baseProduct || '').trim();
            if (!normalizedBaseProduct) {
                return normalizedBaseProduct;
            }

            if (shouldAddVolte && !/volte/i.test(normalizedBaseProduct)) {
                if (/^\(.*\)$/.test(normalizedBaseProduct)) {
                    return normalizedBaseProduct.replace(/\)\s*$/, ' - VoLTE)');
                }
                return `${normalizedBaseProduct} - VoLTE`;
            }

            if (!shouldAddVolte && /volte/i.test(normalizedBaseProduct)) {
                return normalizedBaseProduct
                    .replace(/\s*-\s*VoLTE\s*\)/i, ')')
                    .replace(/\s*-\s*VoLTE/i, '')
                    .replace(/\(\s*/g, '(')
                    .trim();
            }

            return normalizedBaseProduct;
        }

        function getCurrentRbsBaseProduct() {
            const fallback = '(VOZ - DATOS - SMS - MMS)';

            const activePresetKey = getResolvedPresetKey();
            const preset = EVENT_PRESETS[activePresetKey];
            const idx = parseInt(presetFallaSelect?.value, 10);

            const presetBaseProduct = (!isNaN(idx) && preset?.fallas?.[idx]?.producto) ? preset.fallas[idx].producto : fallback;

            return normalizeRbsBaseProduct(presetBaseProduct);
        }

        function applyRbsProduct(baseProduct = null, clearWithoutSelection = false) {
            const activePreset = getResolvedPresetKey();
            if (activePreset !== 'rbs') return;

            const selected = getSelectedNetElements();

            if (!IS_MIT_MODE && baseProduct && /^tuenti\s*-\s*/i.test(baseProduct)) {
                if (tuentiPrefixCheck) tuentiPrefixCheck.checked = true;
                syncTuentiPrefixUI();
                baseProduct = stripTuentiPrefix(baseProduct);
            }

            if (selected.length === 0) {
                if (clearWithoutSelection) {
                    setProductFieldValue('');
                }
                if (productRichEditor) {
                    productRichEditor.dataset.placeholder = EMPTY_NET_ELEMENT_PRODUCT_HINT;
                }
                return;
            }

            if (IS_MIT_MODE) {
                setProductFieldValue(buildConfiguredProductValue(selected, baseProduct));
            } else {
                const resolvedBaseProduct = normalizeRbsBaseProduct(
                    baseProduct || getCurrentRbsBaseProduct()
                );
                setProductFieldValue(buildRbsProductValue(selected, resolvedBaseProduct, isTuentiPrefixActive()));
            }

            if (productRichEditor) {
                productRichEditor.dataset.placeholder = EMPTY_NET_ELEMENT_PRODUCT_HINT;
            }
        }

        // Initialize from old value if any
        if (netElementHidden && netElementHidden.value) {
            const oldVals = parseNetElementValues(netElementHidden.value);
            netChecks.forEach(chk => {
                if (oldVals.includes(chk.value)) {
                    chk.checked = true;
                }
            });
            if (oldVals.length > 0) {
                netElementHidden.value = formatNetElementValue(oldVals);
                if (oldVals.every(value => MOBILE_NET_ELEMENT_SET.has(value))) {
                    syncExistingRbsProductDisplay(oldVals);
                }
            }
        }
        netChecks.forEach(chk => {
            chk.addEventListener('change', () => {
                const selected = getSelectedNetElements();
                netElementHidden.value = formatNetElementValue(selected);
                updateRbsProduct();
            });
        });
        tuentiPrefixCheck?.addEventListener('change', () => {
            syncTuentiPrefixUI();
            updateRbsProduct();
        });
        document.querySelectorAll('input[name="publishing_group_choice"]').forEach(radio => {
            radio.addEventListener('change', () => {
                document.querySelectorAll('.group-radio-pill').forEach(pill => pill.classList.remove('active'));
                radio.closest('.group-radio-pill')?.classList.add('active');
                updateConfiguredProduct();
            });
        });
        document.querySelectorAll('.toggle-pill, .service-checkbox-pill').forEach(pill => {
            pill.addEventListener('click', (e) => {
                e.preventDefault();
                const chk = pill.querySelector('input[type="checkbox"]');
                if (!chk) return;
                chk.checked = !chk.checked;
                pill.classList.toggle('active', chk.checked);
                pill.classList.toggle('is-checked', chk.checked);
                updateConfiguredProduct();
            });
        });
        netElementManualInput?.addEventListener('input', () => {
            if (getResolvedPresetKey() === 'libre') {
                netElementHidden.value = netElementManualInput.value;
            }
        });
        netElementManualInput?.addEventListener('blur', () => {
            if (getResolvedPresetKey() === 'libre') {
                netElementManualInput.value = netElementManualInput.value.trim();
                netElementHidden.value = netElementManualInput.value;
            }
        });
        function updateRbsProduct() {
            const activePreset = getResolvedPresetKey();
            if (activePreset !== 'rbs') return;
            const selected = getSelectedNetElements();
            const symptomField = document.querySelector('[name="symptom"]');
            if (selected.length === 0) {
                applyRbsProduct(null, true);
                if (symptomField && !IS_MIT_MODE) {
                    symptomField.value = '';
                    symptomField.style.height = 'auto';
                }
                return;
            }
            applyRbsProduct();
            if (!IS_MIT_MODE && symptomField && !isPerformanceFallaSelected()) {
                symptomField.value = buildRbsSymptom();
                symptomField.style.height = 'auto';
                symptomField.style.height = symptomField.scrollHeight + 'px';
            }
        }
        // Event Preset — maneja visibilidad dinámica de secciones
        const presetFallaGroup = document.getElementById('presetFallaGroup');
        const presetFallaSelect = document.getElementById('presetFallaSelect');
        const presetFallaMulti = document.getElementById('presetFallaMulti');
        const presetFallaMultiHint = document.getElementById('presetFallaMultiHint');
        const plataformasEditGroup = document.getElementById('plataformasEditGroup');
        const plataformasEditMulti = document.getElementById('plataformasEditMulti');
        const configFieldsGroup = document.getElementById('configFieldsGroup');
        const netElementPills = document.getElementById('netElementPills');
        const netElementPresetDisplay = document.getElementById('netElementPresetDisplay');
        const netElementPresetValue = document.getElementById('netElementPresetValue');
        const speechPresetsRbs = document.getElementById('speechPresetsRbs');
        const nocIncidentGroup = document.getElementById('nocIncidentGroup');
        const nocIncidentSelect = document.getElementById('nocIncidentPreset');
        const nocIncidentHintMir = document.getElementById('nocIncidentHintMir');
        const nocIncidentHintTv = document.getElementById('nocIncidentHintTv');
        const nocIncidentPicker = document.getElementById('nocIncidentPicker');
        const eventPresetPicker = document.getElementById('eventPresetPicker');
        const presetFallaPicker = document.getElementById('presetFallaPicker');
        const performanceSitesGroup = document.getElementById('performanceSitesGroup');
        const performanceSiteInput = document.getElementById('performanceSiteInput');
        const performanceSiteDropdown = document.getElementById('performanceSiteDropdown');
        const performanceSitesContainer = document.getElementById('performanceSitesContainer');
        const performanceSitesCountBadge = document.getElementById('performanceSitesCountBadge');
        const btnPerformanceAddSiteManual = document.getElementById('btnPerformanceAddSiteManual');
        let performanceSites = [];
        let performanceSearchTimeout = null;

        function isPerformanceFallaSelected() {
            const activePreset = getResolvedPresetKey();
            if (activePreset !== 'rbs') return false;
            const idx = parseInt(presetFallaSelect?.value, 10);
            const preset = EVENT_PRESETS['rbs'];
            return !isNaN(idx) && preset?.fallas?.[idx]?.falla === 'Problemas de performance de Red';
        }

        function syncPerformanceSitesVisibility() {
            const active = isPerformanceFallaSelected();
            if (performanceSitesGroup) {
                performanceSitesGroup.style.display = active ? 'block' : 'none';
            }
            if (active) {
                renderPerformanceSites();
            }
        }

        function renderPerformanceSites() {
            if (!performanceSitesContainer) return;
            if (performanceSitesCountBadge) {
                if (performanceSites.length > 0) {
                    performanceSitesCountBadge.textContent = performanceSites.length;
                    performanceSitesCountBadge.style.display = 'inline-block';
                } else {
                    performanceSitesCountBadge.style.display = 'none';
                }
            }

            if (!performanceSites.length) {
                performanceSitesContainer.innerHTML = `
                    <div style="font-size: 0.76rem; color: var(--text-muted, #94a3b8); font-style: italic; padding: 0.4rem 0.2rem;">
                        No hay sitios agregados. Podés buscar por código o nombre arriba para sumarlos a dedo.
                    </div>
                `;
                return;
            }

            let html = '';
            performanceSites.forEach(site => {
                const mapSoporteUrl = `/mapa-soporte?sitio=${encodeURIComponent(site.code)}`;
                const alarmasRbsUrl = `/mapas/alarmas-radiobases?sitio=${encodeURIComponent(site.code)}`;

                html += `
                    <div class="performance-site-card" data-site-code="${escapeHtml(site.code)}">
                        <div class="performance-site-card-header">
                            <div style="display: flex; align-items: center; gap: 0.45rem;">
                                <i class="fas fa-broadcast-tower" style="color: var(--accent-violet, #a855f7); font-size: 0.85rem;"></i>
                                <strong style="color: #fff; font-size: 0.84rem;">${escapeHtml(site.code)}</strong>
                                ${site.name ? `<span style="font-size: 0.76rem; color: #cbd5e1;">${escapeHtml(site.name)}</span>` : ''}
                            </div>
                            <div style="display: flex; align-items: center; gap: 0.4rem;">
                                <a href="${mapSoporteUrl}" target="_blank" rel="noopener noreferrer" class="site-ext-link" title="Abrir en Mapa Soporte">
                                    <i class="fas fa-map-marked-alt"></i> Mapa Soporte
                                </a>
                                <a href="${alarmasRbsUrl}" target="_blank" rel="noopener noreferrer" class="site-ext-link" title="Abrir en Alarmas RBS">
                                    <i class="fas fa-bell"></i> Alarmas RBS
                                </a>
                                <button type="button" class="btn btn-sm btn-link text-danger btn-remove-site" data-site="${escapeHtml(site.code)}" style="padding: 0 0.25rem; font-size: 0.85rem; line-height: 1;" title="Quitar sitio">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            });
            performanceSitesContainer.innerHTML = html;

            performanceSitesContainer.querySelectorAll('.btn-remove-site').forEach(btn => {
                btn.addEventListener('click', () => {
                    removePerformanceSite(btn.dataset.site);
                });
            });
        }

        function addPerformanceSite(siteData) {
            if (!siteData || !siteData.code) return;
            const normCode = siteData.code.trim().toUpperCase();
            if (!normCode) return;
            const existing = performanceSites.find(s => s.code.toUpperCase() === normCode);
            if (existing) {
                if (siteData.name && !existing.name) {
                    existing.name = siteData.name;
                    renderPerformanceSites();
                }
                return;
            }
            performanceSites.push({
                code: normCode,
                name: siteData.name || ''
            });
            renderPerformanceSites();
            updatePerformanceSymptom();
        }

        function removePerformanceSite(code) {
            performanceSites = performanceSites.filter(s => s.code.toUpperCase() !== code.toUpperCase());
            renderPerformanceSites();
            updatePerformanceSymptom();
        }

        function updatePerformanceSymptom() {
            if (IS_MIT_MODE || !isPerformanceFallaSelected()) return;
            const symptomField = document.querySelector('[name="symptom"]');
            if (!symptomField) return;

            if (!performanceSites.length) {
                symptomField.value = 'Se verifican problemas de degradación y performance de red en sitios móviles';
            } else {
                const siteCodes = performanceSites.map(s => s.code);
                const prefix = performanceSites.length === 1
                    ? 'Se verifican problemas de degradación y performance de red en sitio móvil: '
                    : 'Se verifican problemas de degradación y performance de red en sitios móviles: ';
                symptomField.value = prefix + siteCodes.join(' - ');
            }
            symptomField.style.height = 'auto';
            symptomField.style.height = symptomField.scrollHeight + 'px';
        }

        function initializePerformanceSitesFromSymptom() {
            if (!isPerformanceFallaSelected()) return;
            const symptomField = document.querySelector('[name="symptom"]');
            if (!symptomField || !symptomField.value) return;
            const match = symptomField.value.match(/sitios?\s+móviles?:\s*(.+)$/i);
            if (!match) return;
            const rawSites = match[1].split(/\s*[-–,]\s*/);
            rawSites.forEach(raw => {
                const clean = raw.replace(/\(.*?\)/g, '').trim().toUpperCase();
                if (clean && !performanceSites.find(s => s.code === clean)) {
                    performanceSites.push({
                        code: clean,
                        name: ''
                    });
                }
            });
            renderPerformanceSites();
        }

        if (performanceSiteInput && performanceSiteDropdown) {
            performanceSiteInput.addEventListener('input', () => {
                if (performanceSearchTimeout) clearTimeout(performanceSearchTimeout);
                const query = performanceSiteInput.value.trim();
                if (query.length < 2) {
                    performanceSiteDropdown.style.display = 'none';
                    performanceSiteDropdown.innerHTML = '';
                    return;
                }
                performanceSearchTimeout = setTimeout(() => {
                    fetch(`/mapas/alarmas-radiobases/sitios?search_type=all&term=${encodeURIComponent(query)}`)
                        .then(res => res.json())
                        .then(items => {
                            if (!Array.isArray(items) || items.length === 0) {
                                performanceSiteDropdown.innerHTML = '<div style="padding: 0.5rem 0.8rem; font-size: 0.78rem; color: #94a3b8;">No se encontraron sitios</div>';
                                performanceSiteDropdown.style.display = 'block';
                                return;
                            }
                            let dropHtml = '';
                            items.slice(0, 10).forEach(item => {
                                const siteCode = item.sitio || item.code || '';
                                const siteName = item.emplazamiento || item.name || '';
                                const loc = [item.localidad, item.provincia].filter(Boolean).join(', ');
                                dropHtml += `
                                    <div class="site-dropdown-item" data-code="${escapeHtml(siteCode)}" data-name="${escapeHtml(siteName)}">
                                        <div>
                                            <strong style="color: #fff; font-size: 0.82rem;">${escapeHtml(siteCode)}</strong>
                                            ${siteName ? `<span style="color: #cbd5e1; font-size: 0.76rem; margin-left: 0.4rem;">${escapeHtml(siteName)}</span>` : ''}
                                        </div>
                                        ${loc ? `<div style="font-size: 0.7rem; color: #94a3b8;">${escapeHtml(loc)}</div>` : ''}
                                    </div>
                                `;
                            });
                            performanceSiteDropdown.innerHTML = dropHtml;
                            performanceSiteDropdown.style.display = 'block';

                            performanceSiteDropdown.querySelectorAll('.site-dropdown-item').forEach(el => {
                                el.addEventListener('click', () => {
                                    const code = el.dataset.code;
                                    const name = el.dataset.name;
                                    addPerformanceSite({ code, name });
                                    performanceSiteInput.value = '';
                                    performanceSiteDropdown.style.display = 'none';
                                });
                            });
                        })
                        .catch(() => {
                            performanceSiteDropdown.style.display = 'none';
                        });
                }, 250);
            });

            performanceSiteInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const firstItem = performanceSiteDropdown.querySelector('.site-dropdown-item');
                    if (firstItem && performanceSiteDropdown.style.display !== 'none') {
                        firstItem.click();
                    } else if (performanceSiteInput.value.trim()) {
                        btnPerformanceAddSiteManual?.click();
                    }
                }
            });

            btnPerformanceAddSiteManual?.addEventListener('click', () => {
                const val = performanceSiteInput.value.trim().toUpperCase();
                if (val) {
                    const tokens = val.split(/[\s,;]+/).map(t => t.trim()).filter(Boolean);
                    tokens.forEach(token => {
                        addPerformanceSite({ code: token, name: '' });
                    });
                    performanceSiteInput.value = '';
                    performanceSiteDropdown.style.display = 'none';
                }
            });

            document.addEventListener('click', (e) => {
                if (!e.target.closest('#performanceSitesGroup')) {
                    performanceSiteDropdown.style.display = 'none';
                }
            });
        }
        const swapUploadSection = document.getElementById('sectionSwapUpload');
        const swapFileInput = document.getElementById('swapFileInput');
        const swapDropzone = document.getElementById('swapDropzone');
        const swapFileRemove = document.getElementById('swapFileRemove');
        const swapFileName = document.getElementById('swapFileName');
        const swapFileSize = document.getElementById('swapFileSize');
        const swapFileError = document.getElementById('swapFileError');
        const swapEmptyState = swapDropzone?.querySelector('[data-swap-state="empty"]');
        const swapSelectedState = swapDropzone?.querySelector('[data-swap-state="selected"]');
        const formatSwapFileSize = bytes => {
            if (!Number.isFinite(bytes) || bytes <= 0) return '0 KB';
            const units = ['B', 'KB', 'MB'];
            const unitIndex = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
            const value = bytes / (1024 ** unitIndex);
            return `${value.toLocaleString('es-AR', { maximumFractionDigits: unitIndex === 0 ? 0 : 1 })} ${units[unitIndex]}`;
        };
        function showSwapFileError(message = '') {
            if (!swapDropzone || !swapFileError) return;
            swapDropzone.classList.toggle('has-error', Boolean(message));
            swapFileError.hidden = !message;
            swapFileError.textContent = message;
        }
        function clearSwapFileSelection(shouldFocus = false) {
            if (swapFileInput) swapFileInput.value = '';
            swapDropzone?.classList.remove('has-file', 'has-error', 'is-dragging', 'is-uploading');
            if (swapEmptyState) swapEmptyState.hidden = false;
            if (swapSelectedState) swapSelectedState.hidden = true;
            showSwapFileError('');
            if (shouldFocus) swapDropzone?.focus();
        }
        function renderSwapFile(file) {
            if (!file) {
                clearSwapFileSelection();
                return false;
            }
            if (!/\.xlsx$/i.test(file.name || '')) {
                clearSwapFileSelection();
                showSwapFileError('El archivo debe tener extensión .xlsx.');
                return false;
            }
            if (file.size > 10 * 1024 * 1024) {
                clearSwapFileSelection();
                showSwapFileError('El XLSX supera el máximo permitido de 10 MB.');
                return false;
            }
            if (swapFileName) swapFileName.textContent = file.name;
            if (swapFileSize) swapFileSize.textContent = formatSwapFileSize(file.size);
            if (swapEmptyState) swapEmptyState.hidden = true;
            if (swapSelectedState) swapSelectedState.hidden = false;
            swapDropzone?.classList.add('has-file');
            showSwapFileError('');
            return true;
        }
        if (swapDropzone && swapFileInput) {
            swapDropzone.addEventListener('click', event => {
                if (event.target.closest('#swapFileRemove')) return;
                swapFileInput.click();
            });
            swapDropzone.addEventListener('keydown', event => {
                if (event.target.closest('#swapFileRemove')) return;
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    swapFileInput.click();
                }
            });
            ['dragenter', 'dragover'].forEach(eventName => {
                swapDropzone.addEventListener(eventName, event => {
                    event.preventDefault();
                    swapDropzone.classList.add('is-dragging');
                });
            });
            ['dragleave', 'drop'].forEach(eventName => {
                swapDropzone.addEventListener(eventName, event => {
                    event.preventDefault();
                    swapDropzone.classList.remove('is-dragging');
                });
            });
            swapDropzone.addEventListener('drop', event => {
                const file = event.dataTransfer?.files?.[0];
                if (!file) return;
                try {
                    const transfer = new DataTransfer();
                    transfer.items.add(file);
                    swapFileInput.files = transfer.files;
                } catch (error) {
                    showSwapFileError('No se pudo adjuntar el archivo arrastrado. Seleccionalo desde tu equipo.');
                    return;
                }
                renderSwapFile(file);
            });
            swapFileInput.addEventListener('change', () => renderSwapFile(swapFileInput.files?.[0]));
            swapFileRemove?.addEventListener('click', event => {
                event.stopPropagation();
                clearSwapFileSelection(true);
            });
        }
        const nocIncidentOptionsMap = new Map(
            NOC_INCIDENT_OPTIONS.map(option => [String(option.id), option])
        );
        function syncGlobalPickerOpenState() {
            const hasOpenPicker = Array.from(simpleSelectPickerRegistry.values())
                .some(({ pickerEl }) => pickerEl?.classList.contains('is-open'));
            document.body.classList.toggle('has-open-picker', hasOpenPicker);
        }
        function getSelectOptionLabel(selectEl, value = '') {
            const matchedOption = Array.from(selectEl?.options || [])
                .find(option => option.value === value);
            return matchedOption?.textContent?.trim() || '';
        }
        function getPickerBoundaryAncestor(element) {
            let current = element?.parentElement || null;
            while (current && current !== document.body && current !== document.documentElement) {
                const computedStyle = window.getComputedStyle(current);
                const overflowY = computedStyle.overflowY || '';
                const overflow = computedStyle.overflow || '';
                const createsBoundary = [overflowY, overflow].some(value => value && value !== 'visible');
                if (createsBoundary) {
                    return current;
                }
                current = current.parentElement;
            }
            return null;
        }
        function getPickerAvailableSpace(triggerEl, boundaryEl = null) {
            const triggerRect = triggerEl.getBoundingClientRect();
            if (!boundaryEl) {
                const scrollingEl = document.scrollingElement || document.documentElement;
                const visibleBelow = Math.max(0, window.innerHeight - triggerRect.bottom);
                const visibleAbove = Math.max(0, triggerRect.top);
                const scrollBelow = Math.max(0, scrollingEl.scrollHeight - (window.scrollY + window.innerHeight));
                const scrollAbove = Math.max(0, window.scrollY);
                return {
                    visibleBelow,
                    visibleAbove,
                    below: visibleBelow + scrollBelow,
                    above: visibleAbove + scrollAbove,
                };
            }

            const boundaryRect = boundaryEl.getBoundingClientRect();
            const computedStyle = window.getComputedStyle(boundaryEl);
            const canScrollBoundary = [computedStyle.overflowY, computedStyle.overflow]
                .some(value => /(auto|scroll|overlay)/.test(value || ''));
            const visibleBelow = Math.max(0, boundaryRect.bottom - triggerRect.bottom);
            const visibleAbove = Math.max(0, triggerRect.top - boundaryRect.top);
            const scrollBelow = canScrollBoundary
                ? Math.max(0, boundaryEl.scrollHeight - boundaryEl.scrollTop - boundaryEl.clientHeight)
                : 0;
            const scrollAbove = canScrollBoundary
                ? Math.max(0, boundaryEl.scrollTop)
                : 0;

            return {
                visibleBelow,
                visibleAbove,
                below: visibleBelow + scrollBelow,
                above: visibleAbove + scrollAbove,
            };
        }
        function syncSimpleSelectPickerPlacement(pickerEl) {
            if (!pickerEl) return;
            const triggerEl = pickerEl.querySelector('.preset-picker-trigger');
            const menuEl = pickerEl.querySelector('.preset-picker-menu');
            if (!triggerEl || !menuEl) return;
            pickerEl.classList.remove('open-upward');
            const forcedDirection = String(pickerEl.dataset.pickerDirection || '').toLowerCase();
            if (forcedDirection === 'down') {
                return;
            }
            if (forcedDirection === 'up') {
                pickerEl.classList.add('open-upward');
                return;
            }
            const boundaryEl = getPickerBoundaryAncestor(pickerEl);
            const availableSpace = getPickerAvailableSpace(triggerEl, boundaryEl);
            const maxVisibleHeight = Math.min(320, Math.round(window.innerHeight * 0.42));
            const menuHeight = Math.min(menuEl.scrollHeight || 0, maxVisibleHeight);
            const neededSpace = Math.max(180, menuHeight + 16);
            const spaceBelow = availableSpace.below;
            const spaceAbove = availableSpace.above;
            if (spaceBelow < neededSpace && spaceAbove > spaceBelow) {
                pickerEl.classList.add('open-upward');
            }
        }
        function closeSimpleSelectPicker(pickerEl) {
            if (!pickerEl) return;
            const trigger = pickerEl.querySelector('.preset-picker-trigger');
            const sectionEl = pickerEl.closest('.form-section');

            if (pickerEl._closeTimer) {
                clearTimeout(pickerEl._closeTimer);
                pickerEl._closeTimer = null;
            }

            pickerEl.classList.remove('is-open');
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }

            syncGlobalPickerOpenState();

            pickerEl._closeTimer = setTimeout(() => {
                if (pickerEl.classList.contains('is-open')) {
                    return;
                }
                pickerEl.classList.remove('open-upward');
                const hasOtherOpenPicker = sectionEl && sectionEl.querySelector('.preset-picker.is-open');
                if (!hasOtherOpenPicker) {
                    sectionEl?.classList.remove('is-picker-open');
                }
                // -----------------------------

                syncGlobalPickerOpenState();
                pickerEl._closeTimer = null;
            }, 180);
        }
        function closeAllSimpleSelectPickers(exceptPicker = null) {
            simpleSelectPickerRegistry.forEach(({ pickerEl }) => {
                if (pickerEl !== exceptPicker) {
                    closeSimpleSelectPicker(pickerEl);
                }
            });
        }
        function syncSimpleSelectPickerState(selectEl) {
            const config = simpleSelectPickerRegistry.get(selectEl);
            if (!config) return;
            const { pickerEl, triggerEl, optionEls, placeholderText } = config;
            const selectedValue = selectEl?.value || '';
            const selectedLabel = getSelectOptionLabel(selectEl, selectedValue) || placeholderText;
            const triggerText = triggerEl.querySelector('.preset-picker-trigger-text');
            if (triggerText) {
                triggerText.textContent = selectedLabel;
            }
            triggerEl.classList.toggle('is-placeholder', selectedValue === '');
            triggerEl.disabled = !!selectEl.disabled || optionEls.length === 0;
            pickerEl.classList.toggle('is-disabled', triggerEl.disabled);
            optionEls.forEach(optionEl => {
                optionEl.classList.toggle('is-selected', optionEl.dataset.value === selectedValue);
            });
        }
        function syncSimpleSelectPickers(selectEls = []) {
            selectEls.filter(Boolean).forEach(selectEl => syncSimpleSelectPickerState(selectEl));
        }
        function buildSimpleSelectPicker(selectEl, pickerEl) {
            if (!selectEl || !pickerEl) return;
            const placeholderText = getSelectOptionLabel(selectEl, '') || 'Seleccionar';
            pickerEl.classList.remove('is-open', 'open-upward');
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'preset-picker-trigger';
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');
            trigger.innerHTML = `
                <span class="preset-picker-trigger-text">${escapeHtml(placeholderText)}</span>
                <i class="fas fa-chevron-down" aria-hidden="true"></i>
            `;
            const menu = document.createElement('div');
            menu.className = 'preset-picker-menu';
            menu.setAttribute('role', 'listbox');

            const isLocationPicker = pickerEl.classList.contains('location-province-picker');
            let searchInput = null;
            let noResultsEl = null;
            if (isLocationPicker) {
                const searchWrap = document.createElement('div');
                searchWrap.className = 'preset-picker-search-wrap';
                searchWrap.innerHTML = `
                    <div class="preset-picker-search-inner">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input type="text" class="preset-picker-search-input" placeholder="${isRoamingPreset() ? 'Buscar país...' : 'Buscar provincia...'}" aria-label="${isRoamingPreset() ? 'Buscar país' : 'Buscar provincia'}" autocomplete="off">
                    </div>
                `;
                searchInput = searchWrap.querySelector('.preset-picker-search-input');
                menu.appendChild(searchWrap);

                noResultsEl = document.createElement('div');
                noResultsEl.className = 'preset-picker-no-results';
                noResultsEl.style.display = 'none';
                noResultsEl.textContent = isRoamingPreset() ? 'No se encontraron países' : 'No se encontraron provincias';
            }

            Array.from(selectEl.children).forEach(node => {
                if (node.tagName === 'OPTION') {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = `preset-picker-option${node.value === '' ? ' is-clear-option' : ''}`;
                    button.dataset.value = node.value;
                    button.textContent = node.textContent.trim();
                    menu.appendChild(button);
                    return;
                }
                if (node.tagName === 'OPTGROUP') {
                    const group = document.createElement('div');
                    group.className = 'preset-picker-group';
                    const label = document.createElement('div');
                    label.className = 'preset-picker-group-label';
                    label.textContent = node.label;
                    group.appendChild(label);
                    Array.from(node.children).forEach(optionNode => {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'preset-picker-option';
                        button.dataset.value = optionNode.value;
                        button.textContent = optionNode.textContent.trim();
                        group.appendChild(button);
                    });
                    menu.appendChild(group);
                }
            });
            if (noResultsEl) {
                menu.appendChild(noResultsEl);
            }
            pickerEl.innerHTML = '';
            pickerEl.appendChild(trigger);
            pickerEl.appendChild(menu);
            const optionEls = Array.from(menu.querySelectorAll('.preset-picker-option'));
            simpleSelectPickerRegistry.set(selectEl, {
                pickerEl,
                triggerEl: trigger,
                optionEls,
                placeholderText,
            });

            if (searchInput) {
                searchInput.addEventListener('input', () => {
                    const query = normalizeComparableText(searchInput.value.trim());
                    let visibleCount = 0;
                    optionEls.forEach(btn => {
                        if (btn.classList.contains('is-clear-option')) {
                            btn.style.display = query ? 'none' : '';
                            return;
                        }
                        const text = normalizeComparableText(btn.textContent || '');
                        const val = normalizeComparableText(btn.dataset.value || '');
                        const matches = !query || text.includes(query) || val.includes(query);
                        btn.style.display = matches ? '' : 'none';
                        if (matches) visibleCount++;
                    });
                    if (noResultsEl) {
                        noResultsEl.style.display = (query && visibleCount === 0) ? '' : 'none';
                    }
                });
                searchInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        const firstVisible = optionEls.find(btn => !btn.classList.contains('is-clear-option') && btn.style.display !== 'none');
                        if (firstVisible) {
                            firstVisible.click();
                        }
                    } else if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        const firstVisible = optionEls.find(btn => btn.style.display !== 'none');
                        if (firstVisible) {
                            firstVisible.focus();
                        }
                    } else if (e.key === 'Escape') {
                        closeSimpleSelectPicker(pickerEl);
                    }
                });
                searchInput.addEventListener('click', (e) => e.stopPropagation());
            }

            trigger.addEventListener('click', () => {
                if (pickerEl._closeTimer) {
                    clearTimeout(pickerEl._closeTimer);
                    pickerEl._closeTimer = null;
                }
                if (trigger.disabled) return;
                const willOpen = !pickerEl.classList.contains('is-open');
                closeAllSimpleSelectPickers(willOpen ? pickerEl : null);
                pickerEl.classList.toggle('is-open', willOpen);
                trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                pickerEl.closest('.form-section')?.classList.toggle('is-picker-open', willOpen);
                syncGlobalPickerOpenState();
                if (willOpen) {
                    syncSimpleSelectPickerPlacement(pickerEl);
                    if (searchInput) {
                        searchInput.value = '';
                        optionEls.forEach(btn => btn.style.display = '');
                        if (noResultsEl) noResultsEl.style.display = 'none';
                        setTimeout(() => searchInput.focus(), 60);
                    }
                }
            });
            optionEls.forEach(optionEl => {
                optionEl.addEventListener('click', () => {
                    const nextValue = optionEl.dataset.value || '';
                    const hasChanged = selectEl.value !== nextValue;
                    selectEl.value = nextValue;
                    syncSimpleSelectPickerState(selectEl);
                    closeSimpleSelectPicker(pickerEl);
                    if (hasChanged) {
                        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
            });
            if (!selectEl.dataset.simplePickerBound) {
                selectEl.addEventListener('change', () => syncSimpleSelectPickerState(selectEl));
                selectEl.dataset.simplePickerBound = '1';
            }
            if (!simpleSelectPickerDocumentBindingsReady) {
                document.addEventListener('click', event => {
                    simpleSelectPickerRegistry.forEach(({ pickerEl: registeredPicker }) => {
                        if (!registeredPicker.contains(event.target)) {
                            closeSimpleSelectPicker(registeredPicker);
                        }
                    });
                });
                document.addEventListener('keydown', event => {
                    if (event.key === 'Escape') {
                        closeAllSimpleSelectPickers();
                    }
                });
                const syncOpenSimpleSelectPickerPlacements = () => {
                    simpleSelectPickerRegistry.forEach(({ pickerEl: registeredPicker }) => {
                        if (registeredPicker.classList.contains('is-open')) {
                            syncSimpleSelectPickerPlacement(registeredPicker);
                        }
                    });
                };
                window.addEventListener('resize', syncOpenSimpleSelectPickerPlacements);
                document.addEventListener('scroll', syncOpenSimpleSelectPickerPlacements, true);
                simpleSelectPickerDocumentBindingsReady = true;
            }
            syncSimpleSelectPickerState(selectEl);
        }
        buildSimpleSelectPicker(presetTypeSelect, eventPresetPicker);
        buildSimpleSelectPicker(presetFallaSelect, presetFallaPicker);
        buildSimpleSelectPicker(nocIncidentSelect, nocIncidentPicker);
        simpleSelectPickersReady = true;
        const existingPlace = initialStoredPlace || document.getElementById('placeHidden').value;
        setLocationRowsFromPlace(existingPlace);
        syncCountryLocationUI();
        inferredPresetKey = inferPresetKeyFromNetElement(netElementHidden?.value || '');
        if (presetTypeSelect && !presetTypeSelect.value && inferredPresetKey) {
            presetTypeSelect.value = inferredPresetKey;
        }
        syncSimpleSelectPickerState(presetTypeSelect);
        applyNetElementPresetPresentation(inferredPresetKey);
        syncMitServicesChecksVisibility();
        const dynamicSections = {
            ubicacionRed: document.getElementById('sectionUbicacionRed'),
            detalleEvento: document.getElementById('sectionDetalleEvento'),
            tiempos: document.getElementById('sectionTiempos'),
            infoAdicional: document.getElementById('sectionInfoAdicional'),
            actions: document.getElementById('sectionActions'),
            ubicacion: document.getElementById('subsectionUbicacion'),
        };
        function showSection(el, show) {
            if (el) el.style.display = show ? '' : 'none';
        }
        function presetSupportsNocIncident(preset = null) {
            const type = preset?.type || '';

            return ['rbs', 'tv'].includes(type);
        }
        function isNocIncidentCompatibleWithPreset(incident = null, preset = null) {
            const type = preset?.type || '';
            const source = String(incident?.source || '').trim().toLowerCase();

            return (type === 'rbs' && source === 'mir')
                || (type === 'tv' && source === 'tv');
        }
        function syncNocIncidentOptionAvailability(preset = null) {
            if (!nocIncidentSelect) return 0;

            const compatibleIds = new Set(
                NOC_INCIDENT_OPTIONS
                    .filter(incident => isNocIncidentCompatibleWithPreset(incident, preset))
                    .map(incident => String(incident.id))
            );

            Array.from(nocIncidentSelect.options).forEach(option => {
                const isCompatible = option.value === '' || compatibleIds.has(String(option.value));
                option.hidden = !isCompatible;
                option.disabled = !isCompatible;
            });

            const pickerConfig = simpleSelectPickerRegistry.get(nocIncidentSelect);
            pickerConfig?.optionEls.forEach(optionEl => {
                const isCompatible = optionEl.dataset.value === '' || compatibleIds.has(String(optionEl.dataset.value));
                optionEl.hidden = !isCompatible;
                optionEl.disabled = !isCompatible;
            });

            if (nocIncidentSelect.value !== '' && !compatibleIds.has(String(nocIncidentSelect.value))) {
                nocIncidentSelect.value = '';
                closeSimpleSelectPicker(nocIncidentPicker);
            }

            return compatibleIds.size;
        }
        function syncNocIncidentHints(preset = null, shouldShowGroup = true) {
            const type = preset?.type || '';
            showSection(nocIncidentHintMir, shouldShowGroup && type === 'rbs');
            showSection(nocIncidentHintTv, shouldShowGroup && type === 'tv');
        }
        function syncNocIncidentPresetVisibility(preset = null) {
            if (!nocIncidentGroup || !nocIncidentSelect) return;
            const compatibleOptionsCount = syncNocIncidentOptionAvailability(preset);
            const shouldShow = presetSupportsNocIncident(preset) && compatibleOptionsCount > 0;
            showSection(nocIncidentGroup, shouldShow);
            syncNocIncidentHints(preset, shouldShow);
            nocIncidentSelect.disabled = !shouldShow;
            syncSimpleSelectPickerState(nocIncidentSelect);
        }
        syncNocIncidentPresetVisibility(EVENT_PRESETS[presetTypeSelect?.value || inferredPresetKey]);
        function isPlataformasPreset(preset = null) {
            const resolvedPreset = preset || EVENT_PRESETS[presetTypeSelect?.value];
            return resolvedPreset?.type === 'plataformas';
        }
        function isCustomPreset(preset = null) {
            const resolvedPreset = preset || EVENT_PRESETS[presetTypeSelect?.value];
            return resolvedPreset?.type === 'custom';
        }
        let lastPresetKey = presetTypeSelect?.value || inferredPresetKey || '';
        syncTuentiPrefixUI();
        let plataformasLocationSnapshot = null;
        function captureCurrentLocationState() {
            buildPlaceString();
            return {
                place: document.getElementById('placeHidden')?.value || '',
                regions: regionCheckboxes
                    .filter(input => input.checked)
                    .map(input => input.value),
            };
        }
        function restoreLocationState(snapshot = null) {
            const nextSnapshot = snapshot || { place: '', regions: [] };
            setRegionsFromPreset(nextSnapshot.regions || []);
            setLocationRowsFromPlace(nextSnapshot.place || '');
            syncCountryLocationUI();
        }
        function clearPresetGeneratedFields() {
            const speechField = document.getElementById('speechField');
            setProductFieldValue('');
            document.querySelectorAll('[name="symptom"], [name="cause"], [name="incidence"]').forEach(el => {
                el.value = '';
                resizeAutoField(el);
            });
            if (speechField) {
                speechField.value = '';
                resizeAutoField(speechField);
            }
            document.querySelectorAll('.speech-btn').forEach(b => b.classList.remove('active'));
        }
        function buildPlataformasAggregate(selectedFallas = []) {
            if (!selectedFallas.length) {
                return null;
            }
            if (selectedFallas.length === 1) {
                return selectedFallas[0];
            }
            const names = selectedFallas
                .map(falla => String(falla?.falla || '').trim())
                .filter(Boolean);
            const uniqueCauses = [...new Set(selectedFallas
                .map(falla => String(falla?.causa || '').trim())
                .filter(Boolean))];
            const incidenceValues = [...new Set(selectedFallas
                .map(falla => String(falla?.incidence || '').trim())
                .filter(Boolean))];
            const namesSlash = names.join(' / ');
            const namesNatural = formatNaturalList(names);
            return {
                producto: `Plataformas externas (${namesSlash})`,
                sintoma: `Se verifican inconvenientes en las plataformas ${namesNatural}.`,
                causa: uniqueCauses[0] || 'Causas ajenas a nuestro servicio',
                speech: `Sr./Sra. Le confirmo que hemos detectado inconvenientes en las plataformas ${namesNatural}, independientes a nuestros servicios. Le pedimos por favor que aguarde hasta que se restablezcan. Le pedimos disculpas por las molestias ocasionadas. -- Informá al cliente la fecha estimada de solución.`,
                incidence: incidenceValues.length ? incidenceValues.join(' / ') : 'Sin evento asociado',
                regions: [45],
                place: 'PAÍS',
            };
        }
        function inferPlataformasSelectedIndexesFromCurrentData(preset) {
            if (!preset?.fallas?.length) {
                return [];
            }

            const productText = getRichTextPlainText(productCustom?.value || '');
            const symptomText = document.querySelector('[name="symptom"]')?.value || '';
            const speechText = document.getElementById('speechField')?.value || '';
            const incidenceText = document.querySelector('[name="incidence"]')?.value || '';
            const haystack = normalizeComparableText([
                productText,
                symptomText,
                speechText,
                incidenceText,
            ].join(' '));

            return preset.fallas
                .map((falla, index) => ({ index, key: normalizeComparableText(falla?.falla || '') }))
                .filter(item => item.key !== '' && haystack.includes(item.key))
                .map(item => item.index);
        }
        function setCheckedPlataformasIndexes(container, indexes = []) {
            if (!container) {
                return;
            }

            const normalizedIndexes = indexes
                .map(value => parseInt(value, 10))
                .filter(value => !Number.isNaN(value));

            container.querySelectorAll('.preset-falla-multi-check').forEach(input => {
                input.checked = normalizedIndexes.includes(parseInt(input.value, 10));
            });
        }
        function syncPlataformasNetElementState(presetKey, preserveExistingWhenEmpty = false) {
            const preset = EVENT_PRESETS[presetKey];
            if (!isPlataformasPreset(preset)) {
                return;
            }

            const selectedCount = getCheckedPlataformasCount();
            const existingNetElement = String(netElementHidden?.value || '').trim();
            const fallbackNetElement = preserveExistingWhenEmpty && existingNetElement
                ? existingNetElement
                : (preset.netElement || 'Plataformas externas');
            const dynamicNetElement = selectedCount > 1
                ? 'Plataformas externas'
                : (selectedCount === 1 ? 'Plataforma externa' : fallbackNetElement);

            preset.netElement = dynamicNetElement;
            netElementHidden.value = dynamicNetElement;
            updateNetElementFieldPresentation(presetKey);
            renderNetElementPresetValue(presetKey, preset);
        }
        function getSelectedPlataformasFallas(preset) {
            const activeContainer = getActivePlataformasContainer();
            if (!activeContainer || !preset?.fallas?.length) {
                return [];
            }
            return Array.from(activeContainer.querySelectorAll('input[type="checkbox"]:checked'))
                .map(input => preset.fallas[parseInt(input.value, 10)])
                .filter(Boolean);
        }
        function syncPresetFallaMode(preset = null) {
            const isPlataformas = isPlataformasPreset(preset);
            showSection(presetFallaSelect, !isPlataformas);
            showSection(presetFallaPicker, !isPlataformas);
            showSection(presetFallaMulti, isPlataformas);
            showSection(presetFallaMultiHint, isPlataformas);
            if (presetFallaSelect) {
                presetFallaSelect.required = false;
                if (isPlataformas) {
                    presetFallaSelect.value = '';
                }
            }
        }
        function renderPlataformasFallaOptions(preset, targetContainer = null) {
            const container = targetContainer || presetFallaMulti;
            if (!container) return;
            container.innerHTML = '';
            (preset?.fallas || []).forEach((falla, index) => {
                const item = document.createElement('label');
                item.className = 'checkbox-item';
                item.innerHTML = `
                    <input type="checkbox" class="preset-falla-multi-check" value="${index}">
                    <span class="checkbox-box"><i class="fas fa-check"></i></span>
                    <span class="checkbox-text">${escapeHtml(falla.falla)}</span>
                `;
                container.appendChild(item);
            });
        }
        function setRegionsFromPreset(regionIds = []) {
            const normalizedIds = Array.isArray(regionIds)
                ? regionIds.map(id => String(id))
                : [];
            document.querySelectorAll('input[name="region[]"]').forEach(input => {
                input.checked = normalizedIds.includes(input.value);
                input.dispatchEvent(new Event('change'));
            });
            syncCountryLocationUI();
        }
        function setNetElementsFromPreset(netElements = []) {
            if (presetTypeSelect?.value !== 'rbs' || !Array.isArray(netElements)) {
                return;
            }
            const normalizedValues = netElements.map(value => String(value).trim()).filter(Boolean);
            netChecks.forEach(chk => {
                chk.checked = normalizedValues.includes(chk.value);
            });
            netElementHidden.value = formatNetElementValue(normalizedValues);
            updateRbsProduct();
        }
        function applyPresetSchedule(schedule = null) {
            if (!schedule || schedule.day !== 'today') return;
            const startParts = String(schedule.start || '09:00').split(':');
            const finishParts = String(schedule.finish || '17:00').split(':');
            const today = new Date();
            const pad = n => String(n).padStart(2, '0');
            const todayStr = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;
            const startDateField = document.getElementById('startDate');
            const startHourField = document.getElementById('startHour');
            const startMinuteField = document.getElementById('startMinute');
            const finishDateField = document.getElementById('finishDate');
            const finishHourField = document.getElementById('finishHour');
            const finishMinuteField = document.getElementById('finishMinute');
            const estDaysField = document.getElementById('estDays');
            const estHoursField = document.getElementById('estHours');
            const estMinField = document.getElementById('estMin');
            const noEstimateField = document.getElementById('noEstimate');
            if (noEstimateField) {
                noEstimateField.checked = false;
            }
            ['estDays', 'estHours', 'estMin', 'finishDate', 'finishHour', 'finishMinute'].forEach(id => {
                const field = document.getElementById(id);
                if (field) {
                    field.disabled = false;
                    field.style.opacity = '1';
                }
            });
            if (estDaysField && typeof schedule.estimatedDays !== 'undefined') {
                estDaysField.value = String(schedule.estimatedDays);
            }
            if (estHoursField && typeof schedule.estimatedHours !== 'undefined') {
                estHoursField.value = String(schedule.estimatedHours);
            }
            if (estMinField && typeof schedule.estimatedMinutes !== 'undefined') {
                estMinField.value = String(schedule.estimatedMinutes);
            }
            if (startDateField) startDateField.value = todayStr;
            if (startHourField) startHourField.value = pad(parseInt(startParts[0], 10) || 0);
            if (startMinuteField) startMinuteField.value = pad(parseInt(startParts[1], 10) || 0);
            if (finishDateField) finishDateField.value = todayStr;
            if (finishHourField) finishHourField.value = pad(parseInt(finishParts[0], 10) || 0);
            if (finishMinuteField) finishMinuteField.value = pad(parseInt(finishParts[1], 10) || 0);
            syncSimpleSelectPickers([startHourField, startMinuteField, finishHourField, finishMinuteField, estDaysField, estHoursField, estMinField]);
            syncHiddenDateTime('startDate', 'startHour', 'startMinute', 'startTimeReal');
            syncHiddenDateTime('finishDate', 'finishHour', 'finishMinute', 'finishTimeReal');
        }
        function resetIncidentStartFields() {
            const selectedIncident = nocIncidentOptionsMap.get(nocIncidentSelect?.value || '');
            const manualStart = selectedIncident?.autofill_start_time === false;
            const now = new Date();
            const pad = n => String(n).padStart(2, '0');
            if (startDate) startDate.value = manualStart ? '' : `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
            if (startHour) startHour.value = manualStart ? '' : pad(now.getHours());
            if (startMin) startMin.value = manualStart ? '' : pad(now.getMinutes());
            syncSimpleSelectPickers([startHour, startMin]);
            updateStart();
        }

        function applySelectedNocIncidentPreset(selectedId = '', preserveLocations = false) {
            if (!selectedId) return;
            const selectedIncident = nocIncidentOptionsMap.get(String(selectedId));
            if (!selectedIncident) return;

            const activePresetKey = presetTypeSelect?.value || '';
            const isTvOrPlataformas = activePresetKey === 'rbs' ? false : (EVENT_PRESETS[activePresetKey]?.type === 'tv' || EVENT_PRESETS[activePresetKey]?.type === 'plataformas');
            const isHappinessScore = activePresetKey === 'tv_happiness_score';

            if (!preserveLocations && !isTvOrPlataformas && !isHappinessScore && Array.isArray(selectedIncident.regions_suggestion) && selectedIncident.regions_suggestion.length) {
                setRegionsFromPreset(selectedIncident.regions_suggestion);
            }
            if (!preserveLocations && !isTvOrPlataformas && !isHappinessScore) {
                const placeSuggestion = String(selectedIncident.place_suggestion || '').trim();
                if (placeSuggestion) {
                    setLocationRowsFromPlace(placeSuggestion);
                    syncCountryLocationUI();
                }
            }
            if (presetTypeSelect?.value === 'rbs' && Array.isArray(selectedIncident.net_elements_suggestion) && selectedIncident.net_elements_suggestion.length) {
                setNetElementsFromPreset(selectedIncident.net_elements_suggestion);
            }
            const fechaEvento = String(selectedIncident.fecha_evento || '').trim();
            const match = fechaEvento.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
            if (match) {
                const [, year, month, day, hour, minute] = match;
                if (startDate) startDate.value = `${year}-${month}-${day}`;
                if (startHour) startHour.value = hour;
                if (startMin) startMin.value = minute;
                syncSimpleSelectPickers([startHour, startMin]);
                updateStart();
                calcFinish();
            }

            const incidenceField = document.querySelector('[name="incidence"]');
            if (incidenceField) {
                const ticket = formatNocTicketReferenceDisplay(selectedIncident.ticket);
                const selectedWo = String(selectedIncident.wo || '').trim();
                const prefillWo = String(WO_PREFILL?.wo_short || '').trim();
                const prefillNocId = String(WO_PREFILL?.noc_id || '').trim();
                const wo = selectedWo || (String(selectedId) === prefillNocId ? prefillWo : '');
                const hasWo = wo !== '';
                const hasTicket = ticket !== '';

                if (hasTicket && hasWo) {
                    incidenceField.value = `${ticket} // WO ${wo}`;
                } else if (hasWo) {
                    incidenceField.value = `WO ${wo}`;
                } else if (hasTicket) {
                    incidenceField.value = ticket;
                } else {
                    incidenceField.value = 'Sin evento asociado';
                }
                resizeAutoField(incidenceField);
            }
        }
        function reapplySelectedNocIncidentPreset(preserveLocations = false) {
            if (nocIncidentSelect?.value) {
                applySelectedNocIncidentPreset(nocIncidentSelect.value, preserveLocations);
            }
        }
        function clearFormFields() {
            setProductFieldValue('');
            const fields = ['speechField'];
            fields.forEach(id => {
                const el = document.getElementById(id);
                if (el) {
                    el.value = '';
                    resizeAutoField(el);
                }
            });
            document.querySelectorAll('[name="symptom"], [name="cause"], [name="incidence"]').forEach(el => {
                el.value = '';
                resizeAutoField(el);
                if (el.name === 'incidence') el.dispatchEvent(new Event('input'));
            });
            netChecks.forEach(chk => chk.checked = false);
            if (tuentiPrefixCheck) {
                tuentiPrefixCheck.checked = false;
                syncTuentiPrefixUI();
            }
            netElementHidden.value = '';
            if (netElementManualInput) {
                netElementManualInput.value = '';
            }
            document.querySelectorAll('.speech-btn').forEach(b => b.classList.remove('active'));

            // Limpiar regiones y ubicación
            setRegionsFromPreset([]);
            setLocationRowsFromPlace('');
            syncCountryLocationUI();
            performanceSites = [];
            syncPerformanceSitesVisibility();

            resetIncidentStartFields();
            clearFinishFields();
        }
        function handlePresetChange() {
            const presetKey = presetTypeSelect.value;
            const preset = EVENT_PRESETS[presetKey];
            const previousPreset = EVENT_PRESETS[lastPresetKey];
            const isSwap = presetKey === 'swap';
            const submitButton = document.getElementById('btnSubmit');

            showSection(swapUploadSection, isSwap);
            document.querySelectorAll('#formListaMensaje [required]:not(#swapFileInput)').forEach(field => {
                if (field.dataset.swapWasRequired === undefined) {
                    field.dataset.swapWasRequired = field.required ? '1' : '0';
                }
                field.required = isSwap ? false : field.dataset.swapWasRequired === '1';
            });
            if (swapFileInput) {
                swapFileInput.required = false;
                if (!isSwap) {
                    clearSwapFileSelection();
                }
            }
            if (!isSwap && submitButton && !IS_EDIT_MODE) {
                submitButton.innerHTML = '<i class="fas fa-paper-plane"></i> Generar mensaje';
            }

            const wasPlataformas = isPlataformasPreset(previousPreset);
            const isPlataformas = preset?.type === 'plataformas';
            if (!wasPlataformas && isPlataformas) {
                plataformasLocationSnapshot = captureCurrentLocationState();
            } else if (wasPlataformas && !isPlataformas) {
                restoreLocationState(plataformasLocationSnapshot);
            }
            clearFormFields();
            if (productRichEditor) {
                let placeholderText = 'Se completa automáticamente con el preset de falla específica';
                if (preset?.type === 'custom') {
                    placeholderText = 'Completa producto / servicio / afectacion';
                } else if (preset?.type === 'rbs') {
                    placeholderText = 'Se autocompleta con elemento de red / plataforma';
                }
                productRichEditor.setAttribute('data-placeholder', placeholderText);
            }
            presetFallaSelect.innerHTML = '<option value="">— Elegir falla —</option>';
            buildSimpleSelectPicker(presetFallaSelect, presetFallaPicker);
            if (presetFallaMulti) {
                presetFallaMulti.innerHTML = '';
            }
            if (plataformasEditMulti) {
                plataformasEditMulti.innerHTML = '';
            }
            showSection(plataformasEditGroup, false);
            syncPresetFallaMode(null);
            if (!preset) {
                showSection(presetFallaGroup, false);
                showSection(configFieldsGroup, false);
                Object.values(dynamicSections).forEach(s => showSection(s, false));
                applyNetElementPresetPresentation('');
                syncNocIncidentPresetVisibility(false);
                lastPresetKey = presetKey;
                return;
            }
            if (isSwap) {
                showSection(presetFallaGroup, false);
                showSection(configFieldsGroup, false);
                Object.values(dynamicSections).forEach(section => showSection(section, false));
                showSection(dynamicSections.actions, true);
                applyNetElementPresetPresentation('');
                syncNocIncidentPresetVisibility(false);
                showSection(speechPresetsRbs, false);
                if (submitButton) {
                    submitButton.innerHTML = '<i class="fas fa-file-import"></i> Procesar XLSX';
                }
                lastPresetKey = presetKey;
                return;
            }
            if (!IS_EDIT_MODE && !(noEstimate && noEstimate.checked) && hasAnyEstimatedValue()) {
                calcFinish();
            }
            if (isCustomPreset(preset)) {
                showSection(presetFallaGroup, false);
                showSection(configFieldsGroup, true);
                showSection(dynamicSections.ubicacionRed, true);
                showSection(dynamicSections.ubicacion, true);
                showSection(dynamicSections.detalleEvento, true);
                showSection(dynamicSections.tiempos, true);
                showSection(dynamicSections.infoAdicional, true);
                showSection(dynamicSections.actions, true);
                applyNetElementPresetPresentation(presetKey);
                syncNocIncidentPresetVisibility(false);
                syncTuentiPrefixUI();
                syncMitServicesChecksVisibility();
                showSection(speechPresetsRbs, false);

                const funcGroupHidden = document.getElementById('functionalGroupHidden');
                if (funcGroupHidden) {
                    funcGroupHidden.value = '13';
                }

                if (IS_MIT_MODE) {
                    const currentProduct = (productCustom?.value || '').trim();
                    if (!currentProduct || lastPresetKey !== 'libre') {
                        setProductFieldValue('<b>Service Desk Redes (MIT)</b> ');
                    }
                }

                lastPresetKey = presetKey;
                return;
            }
            // Poblar fallas
            preset.fallas.forEach((f, i) => {
                const opt = document.createElement('option');
                opt.value = i;
                opt.textContent = f.falla;
                presetFallaSelect.appendChild(opt);
            });
            buildSimpleSelectPicker(presetFallaSelect, presetFallaPicker);
            if (isPlataformasPreset(preset)) {
                renderPlataformasFallaOptions(preset);
            }
            syncPresetFallaMode(preset);
            showSection(presetFallaGroup, true);
            showSection(configFieldsGroup, true);
            const type = preset.type;
            const isRbs = type === 'rbs';
            if (!isRbs && tuentiPrefixCheck) {
                tuentiPrefixCheck.checked = false;
            }
            syncTuentiPrefixUI();
            syncMitServicesChecksVisibility();
            // Todas las secciones base se muestran
            showSection(dynamicSections.detalleEvento, true);
            showSection(dynamicSections.tiempos, true);
            showSection(dynamicSections.infoAdicional, true);
            showSection(dynamicSections.actions, true);
            // Ubicación y Red: no para plataformas
            showSection(dynamicSections.ubicacionRed, !isPlataformas);
            showSection(dynamicSections.ubicacion, !isPlataformas);
            const isTvOrPlataformas = type === 'plataformas' || (type === 'tv' && presetKey !== 'tv_happiness_score');
            if (isTvOrPlataformas) {
                setRegionsFromPreset([45]);
                setLocationRowsFromPlace('PAÍS');
                syncCountryLocationUI();
            }
            if (presetKey === 'roaming') {
                const currentRows = Array.from(document.querySelectorAll('.location-row'));
                const hasValidCountry = currentRows.some(row => COUNTRIES.includes(row.querySelector('.location-province')?.value));
                if (!hasValidCountry) {
                    setLocationRowsFromPlace('');
                }
            } else if (lastPresetKey === 'roaming') {
                const currentRows = Array.from(document.querySelectorAll('.location-row'));
                const hasValidProv = currentRows.some(row => PROVINCES.includes(row.querySelector('.location-province')?.value));
                if (!hasValidProv) {
                    setLocationRowsFromPlace('');
                }
            }
            if (isPlataformas) {
                const incField = document.querySelector('[name="incidence"]');
                if (incField) {
                    incField.value = 'Sin evento asociado';
                    resizeAutoField(incField);
                    incField.dispatchEvent(new Event('input'));
                }
            }
            // Elemento de red: pills para RBS, badge para el resto
            applyNetElementPresetPresentation(presetKey);
            if (!isRbs && preset.netElement) {
                renderNetElementPresetValue(presetKey, preset);
                netElementHidden.value = preset.netElement;
            }
            syncNocIncidentPresetVisibility(preset);
            // Speech presets manuales solo para RBS
            showSection(speechPresetsRbs, isRbs);
            // Grupo funcional automático según preset
            const funcGroupHidden = document.getElementById('functionalGroupHidden');
            if (funcGroupHidden) {
                if (isRbs) funcGroupHidden.value = '13';
                else if (isPlataformas) funcGroupHidden.value = '62';
                else funcGroupHidden.value = '25';
            }
            if (isRbs) {
                reapplySelectedNocIncidentPreset();
            }
            if (preset.fallas.length === 1) {
                presetFallaSelect.value = "0";
                buildSimpleSelectPicker(presetFallaSelect, presetFallaPicker);
                handleFallaChange();
            }
            if (presetKey !== 'rbs') {
                performanceSites = [];
                syncPerformanceSitesVisibility();
            }
            updateConfiguredProduct();
            lastPresetKey = presetKey;
        }
        function handleFallaChange() {
            const presetKey = presetTypeSelect.value;
            const preset = EVENT_PRESETS[presetKey];
            if (!preset) return;
            const prodField = document.getElementById('productCustom');
            const symptomField = document.querySelector('[name="symptom"]');
            const causeField = document.querySelector('[name="cause"]');
            const speechField = document.getElementById('speechField');
            const incidenceField = document.querySelector('[name="incidence"]');
            let falla = null;
            if (isPlataformasPreset(preset)) {
                falla = buildPlataformasAggregate(getSelectedPlataformasFallas(preset));
                if (!falla) {
                    clearPresetGeneratedFields();
                    return;
                }
            } else {
                const idx = parseInt(presetFallaSelect.value, 10);
                if (isNaN(idx)) return;
                falla = preset.fallas[idx];
                if (!falla) return;
            }
            if (prodField) {
                setProductFieldValue(falla.producto);
            }
            if (!IS_MIT_MODE) {
                if (symptomField) {
                    symptomField.value = falla.sintoma;
                    symptomField.style.height = 'auto';
                    symptomField.style.height = symptomField.scrollHeight + 'px';
                }
                if (causeField) {
                    causeField.value = falla.causa;
                    causeField.style.height = 'auto';
                    causeField.style.height = causeField.scrollHeight + 'px';
                }
                if (speechField) {
                    speechField.value = falla.speech;
                    speechField.style.height = 'auto';
                    speechField.style.height = speechField.scrollHeight + 'px';
                    document.querySelectorAll('.speech-btn').forEach(b => b.classList.remove('active'));
                }
            }
            if (incidenceField && typeof falla.incidence === 'string') {
                incidenceField.value = falla.incidence;
                resizeAutoField(incidenceField);
            }
            if (Array.isArray(falla.regions) && falla.regions.length) {
                setRegionsFromPreset(falla.regions);
            }
            if (typeof falla.place === 'string' && falla.place.trim() !== '') {
                setLocationRowsFromPlace(falla.place);
            }
            syncCountryLocationUI();
            if (falla.schedule) {
                applyPresetSchedule(falla.schedule);
            }
            applyRbsProduct(falla.producto);

            if (isPlataformasPreset(preset)) {
                syncPlataformasNetElementState(presetKey);
            }

            syncPerformanceSitesVisibility();
            if (isPerformanceFallaSelected()) {
                if (!IS_MIT_MODE) {
                    updatePerformanceSymptom();
                }
            } else if (!IS_MIT_MODE && presetKey === 'rbs' && symptomField && getSelectedMobileNetElements().length > 0) {
                symptomField.value = buildRbsSymptom();
                symptomField.style.height = 'auto';
                symptomField.style.height = symptomField.scrollHeight + 'px';
            }
            updateConfiguredProduct();
            reapplySelectedNocIncidentPreset(true);
        }
        presetTypeSelect.addEventListener('change', handlePresetChange);
        presetFallaSelect.addEventListener('change', handleFallaChange);
        presetFallaMulti?.addEventListener('change', function (event) {
            if (event.target instanceof HTMLInputElement && event.target.classList.contains('preset-falla-multi-check')) {
                handleFallaChange();
            }
        });
        plataformasEditMulti?.addEventListener('change', function (event) {
            if (event.target instanceof HTMLInputElement && event.target.classList.contains('preset-falla-multi-check')) {
                handleFallaChange();
            }
        });
        function initializeEditPlataformasState() {
            const presetKey = presetTypeSelect?.value || inferredPresetKey || '';
            const preset = EVENT_PRESETS[presetKey];

            if (!IS_EDIT_MODE || !isPlataformasPreset(preset) || !plataformasEditMulti) {
                showSection(plataformasEditGroup, false);
                return;
            }

            renderPlataformasFallaOptions(preset, plataformasEditMulti);
            setCheckedPlataformasIndexes(plataformasEditMulti, inferPlataformasSelectedIndexesFromCurrentData(preset));
            showSection(plataformasEditGroup, true);
            syncPlataformasNetElementState(presetKey, true);
        }
        initializeEditPlataformasState();
        if (isPerformanceFallaSelected()) {
            syncPerformanceSitesVisibility();
            initializePerformanceSitesFromSymptom();
        }
        // Speech preset buttons
        document.querySelectorAll('.speech-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const key = this.dataset.key;
                const field = document.getElementById('speechField');
                if (field && SPEECHES[key]) {
                    field.value = SPEECHES[key];
                    field.style.height = 'auto';
                    field.style.height = field.scrollHeight + 'px';
                    document.querySelectorAll('.speech-btn').forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                }
            });
        });
        // Auto-resize textareas
        document.querySelectorAll('.field-textarea-auto').forEach(ta => {
            if (ta === productRichEditor) {
                return;
            }
            const resize = () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 256) + 'px'; if (ta.scrollHeight > 256) ta.classList.add('overflowing'); else ta.classList.remove('overflowing'); };
            ta.addEventListener('input', resize);
            resize();
        });
        // Time mode management
        const noEstimate = document.getElementById('noEstimate');
        const startDate = document.getElementById('startDate');
        const startHour = document.getElementById('startHour');
        const startMin = document.getElementById('startMinute');
        const finDate = document.getElementById('finishDate');
        const finHour = document.getElementById('finishHour');
        const finMin = document.getElementById('finishMinute');
        const estDaysEl = document.getElementById('estDays');
        const estHoursEl = document.getElementById('estHours');
        const estMinEl = document.getElementById('estMin');
        const estimateFields = [estDaysEl, estHoursEl, estMinEl].filter(Boolean);
        const finishFields = [finDate, finHour, finMin].filter(Boolean);
        buildSimpleSelectPicker(startHour, document.getElementById('startHourPicker'));
        buildSimpleSelectPicker(startMin, document.getElementById('startMinutePicker'));
        buildSimpleSelectPicker(finHour, document.getElementById('finishHourPicker'));
        buildSimpleSelectPicker(finMin, document.getElementById('finishMinutePicker'));
        buildSimpleSelectPicker(estDaysEl, document.getElementById('estDaysPicker'));
        buildSimpleSelectPicker(estHoursEl, document.getElementById('estHoursPicker'));
        buildSimpleSelectPicker(estMinEl, document.getElementById('estMinPicker'));
        syncSimpleSelectPickers([startHour, startMin, finHour, finMin, estDaysEl, estHoursEl, estMinEl]);

        const syncHiddenDateTime = (dateId, hId, mId, hiddenId) => {
            const dateField = document.getElementById(dateId);
            const hourField = document.getElementById(hId);
            const minuteField = document.getElementById(mId);
            const hidden = document.getElementById(hiddenId);

            if (!dateField || !hourField || !minuteField || !hidden) {
                return;
            }

            const dateVal = dateField.value;
            const hVal = hourField.value;
            const mVal = minuteField.value;

            hidden.value = (dateVal && hVal && mVal)
                ? `${dateVal}T${hVal}:${mVal}`
                : '';
        };

        const updateStart = () => syncHiddenDateTime('startDate', 'startHour', 'startMinute', 'startTimeReal');
        const updateFinish = () => syncHiddenDateTime('finishDate', 'finishHour', 'finishMinute', 'finishTimeReal');

        const clearEstimateFields = () => {
            estimateFields.forEach(field => {
                field.value = '';
            });
            syncSimpleSelectPickers(estimateFields);
        };

        const clearFinishFields = () => {
            if (finDate) finDate.value = '';
            if (finHour) finHour.value = '';
            if (finMin) finMin.value = '';
            syncSimpleSelectPickers([finHour, finMin]);
            updateFinish();
        };

        const autofillFinishDateWithTodayIfEmpty = () => {
            if (!finDate || finDate.value) {
                return;
            }

            const today = new Date();
            const pad = n => String(n).padStart(2, '0');
            finDate.value = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;
            updateFinish();
        };

        const hasAnyEstimatedValue = () => estimateFields.some(field => field.value !== '');

        const setEstimateFieldsDisabled = (disabled) => {
            estimateFields.forEach(field => {
                field.disabled = disabled;
                field.style.opacity = disabled ? '.35' : '1';
            });
            finishFields.forEach(field => {
                field.disabled = disabled;
                field.style.opacity = disabled ? '.35' : '1';
            });
            syncSimpleSelectPickers([finHour, finMin, ...estimateFields]);
        };

        const syncNoEstimateState = () => {
            const isNoEstimate = Boolean(noEstimate && noEstimate.checked);

            setEstimateFieldsDisabled(isNoEstimate);

            if (isNoEstimate) {
                clearEstimateFields();
                clearFinishFields();
            }
        };

        [startDate, startHour, startMin].filter(Boolean).forEach(el => el.addEventListener('change', () => {
            updateStart();
        }));

        [finDate, finHour, finMin].filter(Boolean).forEach(el => el.addEventListener('change', () => {
            updateFinish();

            if (noEstimate && noEstimate.checked) {
                return;
            }

            clearEstimateFields();
        }));

        const calcFinish = () => {
            const startHidden = document.getElementById('startTimeReal')?.value || '';

            if (!startHidden || (noEstimate && noEstimate.checked)) {
                return;
            }

            if (!hasAnyEstimatedValue()) {
                return;
            }

            const parts = startHidden.split(/[T:-]/);
            if (parts.length < 5) {
                return;
            }

            const start = new Date(parts[0], parts[1] - 1, parts[2], parts[3], parts[4]);
            const d = estDaysEl && estDaysEl.value !== '' ? parseInt(estDaysEl.value, 10) || 0 : 0;
            const h = estHoursEl && estHoursEl.value !== '' ? parseInt(estHoursEl.value, 10) || 0 : 0;
            const m = estMinEl && estMinEl.value !== '' ? parseInt(estMinEl.value, 10) || 0 : 0;

            if (d === 0 && h === 0 && m === 0) {
                return;
            }

            const fin = new Date(start);
            fin.setDate(fin.getDate() + d);
            fin.setHours(fin.getHours() + h);
            fin.setMinutes(fin.getMinutes() + m);

            const pad = n => String(n).padStart(2, '0');

            if (finDate) finDate.value = `${fin.getFullYear()}-${pad(fin.getMonth() + 1)}-${pad(fin.getDate())}`;
            if (finHour) finHour.value = pad(fin.getHours());
            if (finMin) finMin.value = pad(fin.getMinutes());
            syncSimpleSelectPickers([finHour, finMin]);

            updateFinish();
        };

        [startDate, startHour, startMin, estDaysEl, estHoursEl, estMinEl]
            .filter(Boolean)
            .forEach(el => el.addEventListener('change', calcFinish));

        if (noEstimate) {
            noEstimate.addEventListener('change', () => {
                syncNoEstimateState();

                if (!noEstimate.checked && hasAnyEstimatedValue()) {
                    calcFinish();
                }

                if (!noEstimate.checked) {
                    autofillFinishDateWithTodayIfEmpty();
                }
            });
        }

        updateStart();
        updateFinish();
        syncNoEstimateState();

        const chkSinEvento = document.getElementById('chkSinEvento');
        const lblSinEvento = document.getElementById('lblSinEvento');
        const incidenceInput = document.querySelector('[name="incidence"]');
        if (chkSinEvento && incidenceInput) {
            function syncSinEventoStyle() {
                if (!lblSinEvento) return;
                const box = document.getElementById('boxSinEvento');
                const txt = document.getElementById('txtSinEvento');
                if (!box) return;

                if (chkSinEvento.checked) {
                    box.style.background = 'var(--accent-violet, #a855f7)';
                    box.style.borderColor = 'var(--accent-violet, #a855f7)';
                    box.style.color = '#fff';
                    lblSinEvento.style.background = 'rgba(168, 85, 247, 0.1)';
                    lblSinEvento.style.borderColor = 'var(--accent-violet, #a855f7)';
                    if (txt) txt.style.color = 'var(--accent-violet, #a855f7)';
                } else {
                    box.style.background = 'transparent';
                    box.style.borderColor = 'var(--text-muted, #6c757d)';
                    box.style.color = 'transparent';
                    lblSinEvento.style.background = 'rgba(255,255,255,0.03)';
                    lblSinEvento.style.borderColor = 'var(--glass-border, rgba(255,255,255,0.1))';
                    if (txt) txt.style.color = 'var(--text-muted, #6c757d)';
                }
            }

            chkSinEvento.addEventListener('change', function () {
                if (this.checked) {
                    incidenceInput.value = 'Sin evento asociado';
                    resizeAutoField(incidenceInput);
                } else {
                    if (incidenceInput.value === 'Sin evento asociado') {
                        incidenceInput.value = '';
                        resizeAutoField(incidenceInput);
                    }
                }
                syncSinEventoStyle();
            });

            incidenceInput.addEventListener('input', function () {
                chkSinEvento.checked = this.value.trim().toLowerCase() === 'sin evento asociado';
                syncSinEventoStyle();
            });

            if (incidenceInput.value.trim().toLowerCase() === 'sin evento asociado') {
                chkSinEvento.checked = true;
                syncSinEventoStyle();
            }
        }

        const shouldAutoCalculateInitialFinish = !IS_EDIT_MODE
            && !document.getElementById('finishTimeReal')?.value
            && !(noEstimate && noEstimate.checked);
        if (shouldAutoCalculateInitialFinish) {
            calcFinish();
        }
        if (nocIncidentSelect) {
            nocIncidentSelect.addEventListener('change', function () {
                const selectedId = this.value;

                // Limpiar SIEMPRE todos los campos dinámicos primero para evitar arrastre
                setNetElementsFromPreset([]);
                clearPresetGeneratedFields();

                const activePresetKey = presetTypeSelect?.value || '';
                const isTvOrPlataformas = activePresetKey === 'rbs' ? false : (EVENT_PRESETS[activePresetKey]?.type === 'tv' || EVENT_PRESETS[activePresetKey]?.type === 'plataformas');
                const isHappinessScore = activePresetKey === 'tv_happiness_score';

                if (isTvOrPlataformas && !isHappinessScore) {
                    setRegionsFromPreset([45]);
                    setLocationRowsFromPlace('PAÍS');
                } else if (!isHappinessScore) {
                    setRegionsFromPreset([]);
                    setLocationRowsFromPlace('');
                }
                syncCountryLocationUI();

                resetIncidentStartFields();

                // Borrar residual de fecha fin
                clearFinishFields();
                if (hasAnyEstimatedValue()) {
                    calcFinish();
                }

                // 2. Aplicar fechas y sugerencias básicas de la DB
                applySelectedNocIncidentPreset(selectedId);

                const selectedIncident = nocIncidentOptionsMap.get(String(selectedId));

                // 3. Obtener el extra MIR si seleccionó una ID válida y aplica MIR.
                if (selectedId && !selectedIncident?.skip_mir_lookup && !isTvOrPlataformas && !isHappinessScore) {
                    triggerMirData(selectedId);
                } else if (selectedIncident?.skip_mir_lookup || isTvOrPlataformas || isHappinessScore) {
                    const iconEl = document.getElementById('mirStatusIcon');
                    if (iconEl) {
                        iconEl.style.display = 'none';
                    }
                }

                handleFallaChange();
            });
            reapplySelectedNocIncidentPreset();
        }

        async function triggerMirData(incidenciaId) {
            const iconEl = document.getElementById('mirStatusIcon');
            if (iconEl) {
                iconEl.style.display = 'inline-block';
                iconEl.innerHTML = '<i class="fas fa-sync fa-spin" style="color: #f97316;"></i>';
            }
            try {
                const resp = await fetch(`${MIR_DATA_BASE_URL}/${incidenciaId}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
                const data = await resp.json();
                if (nocIncidentSelect?.value !== String(incidenciaId)) return;
                if (!data.success) {
                    throw new Error(data.error || 'Sin datos');
                }
                const activePresetKey = presetTypeSelect?.value || '';
                const isTvOrPlataformas = activePresetKey === 'rbs' ? false : (EVENT_PRESETS[activePresetKey]?.type === 'tv' || EVENT_PRESETS[activePresetKey]?.type === 'plataformas');
                const isHappinessScore = activePresetKey === 'tv_happiness_score';

                if (!isTvOrPlataformas && !isHappinessScore && Array.isArray(data.regions) && data.regions.length) {
                    setRegionsFromPreset(data.regions);
                }
                if (!isTvOrPlataformas && !isHappinessScore && data.place) {
                    setLocationRowsFromPlace(data.place);
                    syncCountryLocationUI();
                }
                if (Array.isArray(data.net_elements) && data.net_elements.length) {
                    setNetElementsFromPreset(data.net_elements);
                    updateRbsProduct();
                }
                const selectedIncident = nocIncidentOptionsMap.get(String(incidenciaId));
                if (selectedIncident?.autofill_start_time !== false && data.start_time) {
                    const match = data.start_time.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
                    if (match) {
                        const [, year, month, day, hour, minute] = match;
                        if (startDate) startDate.value = `${year}-${month}-${day}`;
                        if (startHour) startHour.value = hour;
                        if (startMin) startMin.value = minute;
                        syncSimpleSelectPickers([startHour, startMin]);
                        updateStart();
                        calcFinish();
                    }
                }
                if (iconEl) {
                    iconEl.innerHTML = '<i class="fas fa-check-circle" style="color: #10b981;"></i>';
                    setTimeout(() => { iconEl.style.display = 'none'; }, 2500);
                }
            } catch (err) {
                if (iconEl) {
                    iconEl.innerHTML = '<i class="fas fa-exclamation-circle" style="color: #ef4444;" title="Error al consultar"></i>';
                    setTimeout(() => { iconEl.style.display = 'none'; }, 3000);
                }
            }
        }

        function applyWoPrefillFromWorkOrder() {
            const prefill = WO_PREFILL || {};
            if (!prefill.from_wo) return;

            const woDisplay = String(prefill.wo_display || (prefill.wo_short ? `WO ${prefill.wo_short}` : '')).trim();
            const applyIncidence = () => {
                const incidenceField = document.querySelector('[name="incidence"]');
                if (!incidenceField || !woDisplay) return;

                const prefillInc = formatNocTicketReferenceDisplay(prefill.inc);
                let finalVal = woDisplay;
                if (prefillInc) {
                    finalVal = `${prefillInc} // ${woDisplay}`;
                }

                incidenceField.value = finalVal;
                resizeAutoField(incidenceField);
                incidenceField.dispatchEvent(new Event('input', { bubbles: true }));
            };

            const nocId = String(prefill.noc_id || '').trim();
            const prefillNocIncident = nocId ? nocIncidentOptionsMap.get(nocId) : null;
            const prefillInc = formatNocTicketReferenceDisplay(prefill.inc);
            const fallbackPreset = /^UDO\s+\d+$/i.test(prefillInc) ? 'tv_reproduccion' : 'rbs';
            const targetPreset = String(prefill.preset_suggestion || prefillNocIncident?.preset_suggestion || fallbackPreset).trim();

            if (presetTypeSelect && targetPreset) {
                const changedPreset = presetTypeSelect.value !== targetPreset;
                presetTypeSelect.value = targetPreset;
                if (typeof syncSimpleSelectPickerState === 'function') {
                    syncSimpleSelectPickerState(presetTypeSelect);
                }
                if (changedPreset) {
                    handlePresetChange();
                }
            }

            if (nocId && nocIncidentSelect && nocIncidentOptionsMap.has(nocId)) {
                nocIncidentSelect.value = nocId;
                if (typeof syncSimpleSelectPickerState === 'function') {
                    syncSimpleSelectPickerState(nocIncidentSelect);
                }
                nocIncidentSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }

            applyIncidence();
            setTimeout(applyIncidence, 0);
        }

        applyWoPrefillFromWorkOrder();
        // Helpers para loading steps
        function setLoadingStep(stepNum, statusMsg) {
            const steps = document.querySelectorAll('.load-step');
            const lines = document.querySelectorAll('.step-line');
            const statusText = document.getElementById('loadingStatusText');
            const subtitle = document.getElementById('loadingSubtitle');
            const progressBar = document.getElementById('loadingProgress');
            steps.forEach((s, i) => {
                const sn = parseInt(s.dataset.step);
                s.classList.remove('active', 'done');
                if (sn < stepNum) s.classList.add('done');
                else if (sn === stepNum) s.classList.add('active');
            });
            lines.forEach((line, i) => {
                line.classList.toggle('filled', i < stepNum - 1);
            });
            if (statusText) statusText.innerText = statusMsg;
            const pct = Math.min(100, Math.round((stepNum / 4) * 100));
            if (progressBar) progressBar.style.width = pct + '%';
            if (subtitle) subtitle.innerText = LOADING_SUBTITLES[stepNum] || '';
        }
        function showResultModal(type, title, message, eventId, redirectUrl) {
            const overlay = document.getElementById('resultModal');
            const iconWrap = document.getElementById('resultIconWrap');
            const icon = document.getElementById('resultIcon');
            const titleEl = document.getElementById('resultTitle');
            const msgEl = document.getElementById('resultMessage');
            const eventWrap = document.getElementById('resultEventId');
            const eventVal = document.getElementById('resultEventIdValue');
            const btnEl = document.getElementById('resultBtn');
            iconWrap.className = 'result-icon-wrap ' + type;
            const icons = { success: 'fa-check', error: 'fa-times', warning: 'fa-exclamation' };
            icon.className = 'fas ' + (icons[type] || 'fa-check');
            titleEl.textContent = title;
            msgEl.textContent = message;
            if (eventId) {
                eventWrap.style.display = 'flex';
                eventVal.className = 'event-id-value';
                eventVal.textContent = eventId;
            } else if (type === 'success') {
                eventWrap.style.display = 'flex';
                eventVal.className = 'event-id-value no-id';
                eventVal.textContent = 'ID no capturado automáticamente';
            } else {
                eventWrap.style.display = 'none';
            }
            if (redirectUrl) {
                btnEl.onclick = () => {
                    @if(isset($isModal) && $isModal)
                        if (window.parent && typeof window.parent.closeModalAndReload === 'function') {
                            window.parent.closeModalAndReload();
                        } else {
                            window.location.href = redirectUrl;
                        }
                    @else
                        window.location.href = redirectUrl;
                    @endif
                };
                btnEl.innerHTML = '<i class="fas fa-arrow-right"></i> Continuar';
            } else {
                btnEl.onclick = () => { overlay.classList.remove('active'); };
                btnEl.innerHTML = '<i class="fas fa-redo"></i> Volver al formulario';
            }
            overlay.classList.add('active');
        }
        function showConfirmModal(type, title, message, confirmBtnText, confirmBtnColor, confirmBtnIcon, confirmBigIcon) {
            return new Promise((resolve) => {
                const overlay = document.getElementById('confirmModal');
                const iconWrap = document.getElementById('confirmIconWrap');
                const icon = document.getElementById('confirmIcon');
                const titleEl = document.getElementById('confirmTitle');
                const msgEl = document.getElementById('confirmMessage');
                const submitBtn = document.getElementById('confirmSubmitBtn');
                const cancelBtn = document.getElementById('confirmCancelBtn');

                overlay.classList.add('active');
                iconWrap.className = 'result-icon-wrap ' + (type === 'question' ? 'warning' : type);

                let iconClass = 'fa-question-circle';
                if (confirmBigIcon) {
                    iconClass = confirmBigIcon;
                } else {
                    const icons = { info: 'fa-info-circle', warning: 'fa-exclamation-triangle', question: 'fa-question-circle', error: 'fa-times-circle', success: 'fa-check-circle' };
                    iconClass = icons[type] || 'fa-question-circle';
                }
                icon.className = 'fas ' + iconClass + ' fa-beat-fade';
                icon.style.setProperty('--fa-animation-duration', '2.5s');

                titleEl.textContent = title;
                msgEl.textContent = message;
                submitBtn.innerHTML = '<i class="fas ' + (confirmBtnIcon || 'fa-check') + '"></i> ' + confirmBtnText;

                // Color override removed for standardization
                submitBtn.classList.remove('btn-close-message');

                const handleConfirm = () => {
                    cleanup();
                    resolve(true);
                };
                const handleCancel = () => {
                    cleanup();
                    resolve(false);
                };
                const cleanup = () => {
                    overlay.classList.remove('active');
                    submitBtn.removeEventListener('click', handleConfirm);
                    cancelBtn.removeEventListener('click', handleCancel);
                };

                submitBtn.addEventListener('click', handleConfirm);
                cancelBtn.addEventListener('click', handleCancel);
            });
        }
        const normalizeCauseForValidation = (value) => String(value || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, ' ')
            .trim();
        const isIndeterminateCauseValue = (value) => {
            const normalized = normalizeCauseForValidation(value);
            return normalized !== ''
                && (normalized.includes('determinar') || normalized.includes('indeterminad'));
        };
        const form = document.getElementById('formListaMensaje');
        const btn = document.getElementById('btnSubmit');
        if (form && btn) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                if (!IS_EDIT_MODE && presetTypeSelect?.value === 'swap') {
                    const file = swapFileInput?.files?.[0];
                    if (!file) {
                        showResultModal('warning', 'Archivo requerido', 'Seleccioná el XLSX con los sitios de la campaña Swap.', null, null);
                        showSwapFileError('Seleccioná o arrastrá un archivo XLSX para continuar.');
                        swapDropzone?.focus();
                        return;
                    }
                    if (!/\.xlsx$/i.test(file.name)) {
                        showResultModal('warning', 'Formato inválido', 'El archivo debe tener extensión .xlsx.', null, null);
                        return;
                    }
                    if (file.size > 10 * 1024 * 1024) {
                        showResultModal('warning', 'Archivo demasiado grande', 'El XLSX no puede superar los 10 MB.', null, null);
                        return;
                    }

                    btn.disabled = true;
                    swapDropzone?.classList.add('is-uploading');
                    const loadingOverlay = document.getElementById('loadingOverlay');
                    const loadingTitle = document.getElementById('loadingTitle');
                    const loadingSubtitle = document.getElementById('loadingSubtitle');
                    const loadingStatusText = document.getElementById('loadingStatusText');
                    if (loadingTitle) loadingTitle.innerText = 'Procesando campañas Swap';
                    if (loadingSubtitle) loadingSubtitle.innerText = 'Leyendo y agrupando el archivo por región y semana...';
                    if (loadingStatusText) loadingStatusText.innerText = 'Validando XLSX...';
                    if (loadingOverlay) loadingOverlay.classList.add('active');

                    const uploadData = new FormData();
                    uploadData.append('swap_file', file);

                    try {
                        const response = await fetch(SWAP_UPLOAD_URL, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': CSRF_TOKEN,
                                'Accept': 'application/json',
                            },
                            body: uploadData,
                        });
                        const data = await response.json().catch(() => null);
                        if (!response.ok || !data?.success) {
                            throw new Error(data?.message || `No se pudo importar el XLSX (HTTP ${response.status}).`);
                        }

                        window.location.assign(data.redirect_url);
                    } catch (error) {
                        if (loadingOverlay) loadingOverlay.classList.remove('active');
                        btn.disabled = false;
                        swapDropzone?.classList.remove('is-uploading');
                        showResultModal('error', 'No se pudo importar', error.message || 'Ocurrió un error al procesar el XLSX.', null, null);
                    }
                    return;
                }
                const productVal = syncProductTextareaFromEditor(true);
                const activePreset = EVENT_PRESETS[presetTypeSelect?.value || ''];
                const isPlataformasSelected = isPlataformasPreset(activePreset);
                buildPlaceString();
                if (!IS_EDIT_MODE && !presetTypeSelect?.value) {
                    showResultModal('warning', 'Preset requerido', 'Seleccioná un preset del evento antes de enviar.', null, null);
                    return;
                }
                if (isPlataformasSelected && getSelectedPlataformasFallas(activePreset).length === 0) {
                    showResultModal('warning', 'Falla requerida', 'Seleccioná al menos una falla de plataformas antes de enviar.', null, null);
                    return;
                }
                const placeVal = document.getElementById('placeHidden').value.trim();
                let validLocations = true;
                if (!isPlataformasSelected) {
                    const locationRows = Array.from(document.querySelectorAll('.location-row'));
                    for (const row of locationRows) {
                        const locInput = row.querySelector('.location-localities');
                        if (locInput && !locInput.disabled && locInput.value.trim() === '') {
                            validLocations = false;
                            break;
                        }
                    }
                    if (!placeVal) {
                        const msgTitle = isRoamingPreset() ? 'País requerido' : 'Ubicación requerida';
                        const msgHelp = isRoamingPreset() ? 'Seleccioná el país de destino antes de enviar.' : 'Seleccioná al menos una provincia y sus localidades antes de enviar.';
                        showResultModal('warning', msgTitle, msgHelp, null, null);
                        return;
                    }
                    if (!validLocations) {
                        showResultModal('warning', 'Localidad requerida', 'Debés completar las localidades para las provincias seleccionadas.', null, null);
                        return;
                    }
                }
                const netVal = document.getElementById('netElementHidden').value.trim();
                if (!netVal) {
                    const netElementMeta = getNetElementFieldMeta(presetTypeSelect?.value || '');
                    const netElementTitle = netElementMeta.label === 'Plataforma'
                        ? 'Plataforma requerida'
                        : 'Elemento de red requerido';
                    let netElementHelp = netElementMeta.label === 'Plataforma'
                        ? 'Seleccioná al menos una plataforma según el preset elegido.'
                        : 'Seleccioná al menos un elemento de red según el preset elegido.';
                    if (isCustomPreset(activePreset)) {
                        netElementHelp = 'Completa el elemento de red o plataforma antes de enviar.';
                    }
                    showResultModal('warning', netElementTitle, netElementHelp, null, null);
                    if (isCustomPreset(activePreset)) {
                        netElementManualInput?.focus();
                    }
                    return;
                }
                if (isRoamingPreset() && countryRegionCheckbox) {
                    countryRegionCheckbox.checked = true;
                }
                const regionCheckboxes = document.querySelectorAll('input[name="region[]"]:checked');
                if (regionCheckboxes.length === 0) {
                    showResultModal('warning', 'Región requerida', 'Seleccioná al menos una región afectada.', null, null);
                    return;
                }
                const noEstCheck = document.getElementById('noEstimate');
                const startVal = document.getElementById('startTimeReal').value.trim();
                const finishVal = document.getElementById('finishTimeReal').value.trim();
                if ((!noEstCheck || !noEstCheck.checked) && !finishVal) {
                    showResultModal('warning', 'Horario de finalización requerido', 'Debés completar la fecha y hora de cierre, o marcar "Sin estimación" si no se conoce.', null, null);
                    return;
                }
                if ((!noEstCheck || !noEstCheck.checked) && startVal && finishVal) {
                    const startTimestamp = Date.parse(startVal);
                    const finishTimestamp = Date.parse(finishVal);
                    if (!Number.isNaN(startTimestamp) && !Number.isNaN(finishTimestamp) && finishTimestamp < startTimestamp) {
                        showResultModal('warning', 'Rango horario invalido', 'La fecha y hora de finalización no puede ser anterior a la fecha y hora de inicio.', null, null);
                        document.getElementById('finishDate')?.focus();
                        return;
                    }
                }
                if (false && ACTION === 'close' && startVal && finishVal) {
                    const startTimestamp = Date.parse(startVal);
                    const finishTimestamp = Date.parse(finishVal);
                    if (!Number.isNaN(startTimestamp) && !Number.isNaN(finishTimestamp) && finishTimestamp < startTimestamp) {
                        showResultModal('warning', 'Rango horario invÃ¡lido', 'La fecha y hora de cierre no puede ser anterior a la fecha y hora de inicio.', null, null);
                        document.getElementById('finishDate')?.focus();
                        return;
                    }
                }
                const causeField = document.getElementById('causeField');
                if (ACTION === 'close' && causeField && isIndeterminateCauseValue(causeField.value)) {
                    showResultModal('warning', 'Causa requerida', 'Antes de cerrar el mensaje, actualizá la causa. No puede quedar como "A determinar".', null, null);
                    causeField.focus();
                    return;
                }
                if (!getRichTextPlainText(productVal)) {
                    showResultModal('warning', 'Afectacion requerida', 'Completa el campo Producto / Servicio / Afectacion antes de enviar.', null, null);
                    productRichEditor?.focus();
                    return;
                }
                if (!form.checkValidity()) {
                    form.reportValidity();
                    return;
                }
                let confirmTitle = '';
                let confirmText = '';
                let confirmIconType = 'warning';
                let confirmButtonText = '';
                let confirmButtonColor = '';
                let confirmBigIcon = '';
                let confirmBtnIcon = '';

                if (ACTION === 'close') {
                    confirmTitle = '¿Cerrar evento?';
                    confirmText = 'Se dará cierre definitivo al evento';
                    confirmButtonText = 'Sí, cerrar';
                    confirmButtonColor = 'success';
                    confirmIconType = 'error';
                    confirmBigIcon = 'fa-power-off';
                    confirmBtnIcon = 'fa-power-off';
                } else if (ACTION === 'update') {
                    confirmTitle = '¿Actualizar evento?';
                    confirmText = 'Se actualizará el contenido de este evento';
                    confirmButtonText = 'Sí, actualizar';
                    confirmButtonColor = 'primary';
                    confirmIconType = 'info';
                    confirmBigIcon = 'fa-sync-alt';
                    confirmBtnIcon = 'fa-sync-alt';
                } else {
                    confirmTitle = '¿Generar evento?';
                    confirmText = 'Se generará una nueva lista de mensaje';
                    confirmButtonText = 'Confirmar';
                    confirmButtonColor = 'violet';
                    confirmIconType = 'violet';
                    confirmBigIcon = 'fa-rocket';
                    confirmBtnIcon = 'fa-rocket';
                }

                const isConfirmed = await showConfirmModal(confirmIconType, confirmTitle, confirmText, confirmButtonText, confirmButtonColor, confirmBtnIcon, confirmBigIcon);
                if (isConfirmed) {
                    btn.disabled = true;
                    const loadingOverlay = document.getElementById('loadingOverlay');
                    const loadingTitle = document.getElementById('loadingTitle');
                    const loadingSubtitle = document.getElementById('loadingSubtitle');
                    const loadingStatusText = document.getElementById('loadingStatusText');
                    if (loadingTitle) loadingTitle.innerText = LOADING_TITLE;
                    if (loadingSubtitle) loadingSubtitle.innerText = LOADING_SUBTITLES[1] || '';
                    if (loadingStatusText) loadingStatusText.innerText = LOADING_VALIDATE_STATUS;
                    if (loadingOverlay) loadingOverlay.classList.add('active');
                    setLoadingStep(1, LOADING_VALIDATE_STATUS);
                    setTimeout(() => {
                        setLoadingStep(2, LOADING_SAVE_STATUS);
                        setTimeout(() => {
                            setLoadingStep(3, LOADING_SEND_STATUS);
                            submitToLaravel(form)
                                .then(data => {
                                    if (!data.success) {
                                        if (loadingOverlay) loadingOverlay.classList.remove('active');
                                        btn.disabled = false;
                                        showResultModal('error', 'Error al enviar', data.message || 'No se pudo enviar el evento a LMSJ. Verificá los datos e intentá nuevamente.', null, null);
                                        return;
                                    }
                                    if (data.event_id) {
                                        setLoadingStep(4, LOADING_DONE);
                                        setTimeout(() => {
                                            if (loadingOverlay) loadingOverlay.classList.remove('active');
                                            showResultModal(
                                                'success',
                                                SUCCESS_TITLE,
                                                SUCCESS_MSG,
                                                data.event_id,
                                                resultRedirectUrl()
                                            );
                                        }, 800);
                                        return;
                                    }
                                    setLoadingStep(4, SENT_WARNING_STATUS);
                                    setTimeout(() => {
                                        if (loadingOverlay) loadingOverlay.classList.remove('active');
                                        showResultModal(
                                            'warning',
                                            SENT_WARNING_TITLE,
                                            data.message || 'El evento fue enviado correctamente, pero el número de evento no pudo capturarse automáticamente. Revisá la lista en unos segundos.',
                                            null,
                                            resultRedirectUrl()
                                        );
                                    }, 800);
                                })
                                .catch(() => {
                                    if (loadingOverlay) loadingOverlay.classList.remove('active');
                                    btn.disabled = false;
                                    showResultModal('error', 'Error de conexión', 'No se pudo conectar con el servidor. Verificá tu conexión e intentá nuevamente.', null, null);
                                });
                        }, 250);
                    }, 500);
                }
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.target && e.target.classList.contains('location-localities')) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    let val = e.target.value.trim();
                    if (val !== '' && !val.endsWith(',')) {
                        e.target.value = val + ', ';
                    } else if (val.endsWith(',')) {
                        e.target.value = val + ' ';
                    }
                }
            }
        });

        // Autocompletar Provincia si se elige AMBA
        document.querySelectorAll('input[name="region[]"]').forEach(input => {
            input.addEventListener('change', function () {
                if (this.value === '37' && this.checked) {
                    const firstProvince = document.querySelector('.location-province[data-index="0"]');
                    if (firstProvince) {
                        firstProvince.value = 'BUENOS AIRES';
                        if (typeof syncSimpleSelectPickerState === 'function') {
                            syncSimpleSelectPickerState(firstProvince);
                        }
                        firstProvince.dispatchEvent(new Event('change'));
                    }
                }
            });
        });
    });
</script>
@stop
