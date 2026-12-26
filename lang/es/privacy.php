<?php
/*
 * Created on   : Fri Oct 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : privacy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'dsr_extension' => [
        'closed' => 'El plazo solo puede ampliarse en una solicitud abierta.',
        'first_deadline_passed' => 'El primer plazo ha vencido. La ampliación debe comunicarse a la persona dentro de ese plazo y ya no es posible.',
        'not_later' => 'El nuevo plazo debe ser posterior al actual.',
        'too_late' => 'El plazo puede ampliarse como máximo dos meses más, es decir, hasta el :date.',
    ],
    'retention_area' => [
        'privacy_incidents' => 'Brechas de datos (cerradas)',
        'incoming_invoices_rejected' => 'Facturas recibidas rechazadas',
        'incoming_invoice_mail_text' => 'Correos de acompañamiento de facturas entrantes decididas',
        'incoming_dismissed_files' => 'Archivos «no es factura» recordados (sin coincidencias)',
        'audit_logs' => 'Registro de auditoría',
        'exports' => 'Exportaciones de nómina y tiempos',
        'gobd_financial' => 'Datos con relevancia fiscal',
        'claims' => 'Reclamaciones (cerradas)',
        'location_trip_suggestions' => 'Sugerencias de trayectos del rastro de ubicación (resueltas)',
        'location_time_suggestions' => 'Sugerencias de tiempo del rastro de ubicación (resueltas)',
        'appointment_requests' => 'Solicitudes de cita (decididas)',
        'marketplace_buyers' => 'Datos de compradores de pedidos de marketplace',
        'leads' => 'Leads (no convertidos)',
        'lead_intakes' => 'Expedientes de admisión (tras el plazo de conservación)',
        'applications' => 'Candidaturas (rechazadas/retiradas)',
        'privacy_requests' => 'Solicitudes de afectados (cerradas)',
        'cti_calls' => 'Metadatos de llamadas CTI',
        'idea_maps' => 'Mapas de ideas (papelera)',
        'dictations' => 'Dictados de voz (transcripciones)',
        'problem_reports' => 'Informes de problemas (cerrados)',
        'driver_license_checks' => 'Controles del permiso de conducir',
        'documents_invoice' => 'Facturas (DMS)',
        'passenger_rides' => 'Expedientes de trayectos (datos de lugar y pasajeros)',
        'remote_pending_sessions' => 'Sesiones de asistencia remota (importadas/descartadas)',
        'employee_records' => 'Datos maestros de personal (empleados que causaron baja)',
        'portal_accounts' => 'Accesos al portal (desactivados)',
        'personnel_files' => 'Expedientes de personal (empleados que causaron baja)',
        'customer_master' => 'Datos maestros de clientes (sin operaciones)',
        'customer_intakes' => 'Entradas de clientes (rechazadas o retiradas)',
        // Phase 209: A (MVP-2101)
        'portal_change_requests' => 'Cambios comunicados desde el portal de clientes (cerrados)',
        'time_records' => 'Datos brutos de jornada (asistencias)',
        'location_points' => 'Datos brutos de ubicación (puntos GPS)',
        'documents_general' => 'Documentos (sin relevancia fiscal ni mercantil)',
        'learning_records' => 'Plataforma de aprendizaje (inscripciones, tiempo de aprendizaje, intentos)',
        'learning_certificates' => 'Certificados de la plataforma de aprendizaje (seudonimización)',
    ],

    'requirement' => [
        'avv_required' => 'DPA con el encargado del tratamiento',
        'avv_current' => 'DPA vigente (no vencido)',
        'gvv_required' => 'Acuerdo de corresponsabilidad con el corresponsable',
        'dpia_required' => 'EIPD cuando se requiere una EIPD',
        'tom_assigned' => 'TOM por actividad de tratamiento',
        'tom_proof_current' => 'Pruebas de TOM vigentes (no vencidas)',
    ],
    // Datenkategorien der Datenschutz-Übersicht (Schlüssel == config/privacy.php categories.*.code).
    'category' => [
        'employees' => ['label' => 'Empleados', 'retention' => 'hasta el fin del contrato', 'delete_path' => 'Administrador de la organización → Miembros'],
        'working_time' => ['label' => 'Tiempo de trabajo', 'retention' => '10 años (GoBD)', 'delete_path' => 'bloqueado tras el cierre, no se puede eliminar'],
        'absences' => ['label' => 'Ausencias retribuidas', 'retention' => 'según convenio/ley', 'delete_path' => 'Administrador de la organización tras el plazo'],
        'diary' => ['label' => 'Libro de pedidos', 'retention' => '5 años (configurable)', 'delete_path' => 'Administrador de la organización'],
        'tours' => ['label' => 'Rutas / ubicaciones', 'retention' => '2 años (propuesta)', 'delete_path' => 'borrado automático'],
        'expenses' => ['label' => 'Gastos / gastos de viaje', 'retention' => '10 años (GoBD)', 'delete_path' => 'bloqueado, archivado'],
        'customers' => ['label' => 'Maestro de clientes', 'retention' => 'hasta el fin de la relación comercial + plazo', 'delete_path' => 'Administrador de la organización'],
        'attachments' => ['label' => 'Adjuntos', 'retention' => 'con el registro principal', 'delete_path' => 'junto con el registro principal'],
        'signatures' => ['label' => 'Firmas', 'retention' => 'como el pedido', 'delete_path' => 'junto con el pedido'],
        'qualifications' => ['label' => 'Cualificaciones', 'retention' => 'hasta el fin del contrato', 'delete_path' => 'Administrador de la organización'],
        'push' => ['label' => 'Suscripciones push', 'retention' => 'al darse de baja', 'delete_path' => 'automáticamente al cerrar sesión/limpieza'],
        'audit' => ['label' => 'Registro de auditoría', 'retention' => '24 meses (propuesta)', 'delete_path' => 'tarea de rotación del sistema'],
    ],
    'retention_years' => ':years años',
    // Befunde der Lückenanalyse (ComplianceAnalysisService, gespeichert in der Sprache der Organisation).
    'gap' => [
        'avv_missing' => 'Encargado del tratamiento «:name» sin contrato de encargo',
        'avv_expiring' => 'El contrato de encargo «:name» vence o ha vencido',
        'gvv_missing' => 'Corresponsable «:name» sin acuerdo de corresponsabilidad',
        'dpia_missing' => '«:name» requiere una EIPD pero no tiene una EIPD concluida',
        'tom_missing' => '«:name» sin medidas técnicas y organizativas asignadas',
        'tom_proof_expiring' => 'Las pruebas de medidas técnicas y organizativas vencen o han vencido: :names',
    ],
    'legal_region' => [
        'label' => 'Ámbito jurídico',
        'hint' => 'Determina los plazos de conservación de las propuestas de eliminación y los datos de la documentación de procedimientos. Un cambio se aplica a las futuras propuestas de eliminación.',
    ],
    'tom' => [
        'implementation_status' => 'Estado de implantación',
        'protection_level' => 'Necesidad de protección',
        'protection_level_none' => '— sin definir —',
        'state_save' => 'Guardar estado',
        'state_saved' => 'Estado de implantación y necesidad de protección guardados.',
    ],
    'retention' => [
        'years_label' => 'Plazo de conservación para :area en años',
        'years_unit' => 'años',
        'years_default' => 'Vacío = valor por defecto de la jurisdicción (:years años)',
        'years_own' => 'plazo propio de la organización',
        'years_saved' => 'Plazo de conservación para «:area» guardado.',
    ],
    'disclosure' => [
        'notification_title' => 'Entradas privadas en una respuesta de acceso a datos',
        'notification' => 'Una respuesta conforme al art. 15 RGPD contiene entradas privadas suyas (número: :count; libreta de direcciones personal, notas privadas), porque contienen datos del interesado. Por motivos de protección de datos no se le indica quién la solicitó.',
    ],
];
