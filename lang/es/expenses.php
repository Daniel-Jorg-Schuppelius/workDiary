<?php
/*
 * Created on   : Fri Jun 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : expenses.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'error' => [
        'self_approval' => 'No puede aprobar su propio gasto.',
        'receipt_required' => 'La categoría «:category» exige un recibo. El gasto está guardado, pero no enviado: suba el recibo y envíelo después.',
        'receipt_required_change' => 'La categoría «:category» exige un recibo. El cambio no se ha guardado: suba primero el recibo y cambie después la categoría.',
        'receipt_required_approve' => 'La categoría «:category» exige un recibo, pero el gasto no tiene ninguno. Pida que se añada el recibo o rechace el gasto.',
        'not_submittable' => 'Solo se pueden presentar borradores y gastos rechazados. Este gasto tiene el estado «:status».',
        'invalid_transition' => 'La acción :action no es posible en el estado :status.',
    ],
    'receipt' => [
        'no_vendor' => 'Sin proveedor',
        'link_title' => 'Comprobante contable',
        'link' => 'Vincular',
        'unlink' => 'Quitar vínculo',
        'unlink_confirm' => '¿Quitar el vínculo con el comprobante contable? El gasto volverá a contar como coste propio.',
        'suggestions_hint' => 'Comprobantes con el mismo importe dentro de la ventana temporal. Vincular confirma que es la misma operación — el gasto deja entonces de contar dos veces.',
        'no_suggestions' => 'No se encontró un comprobante coincidente',
        'no_suggestions_hint' => 'Sin vínculo, el gasto se muestra por separado como gasto interno.',
        'no_provider' => 'Sin contabilidad conectada',
        'no_provider_hint' => 'Sin un sistema contable conectado no hay ni sugerencias de comprobantes ni transferencia: el gasto se muestra por separado como gasto interno.',
        'linked' => 'Comprobante :number vinculado.',
        'unlinked' => 'Vínculo eliminado.',
        'voucher_unknown' => 'El comprobante elegido es desconocido o no es un comprobante de compra de esta organización.',
        'voucher_taken' => 'El comprobante :number ya está vinculado a otro gasto.',
        'push_unsupported' => ':program no acepta gastos como comprobantes: vincule un comprobante existente.',
        'title' => 'Archivo del recibo',
        'hint' => 'Adjunte el recibo al gasto — sin él no se puede verificar ni trasladar después a contabilidad.',
        'required_hint' => 'Esta categoría exige un recibo. Puede guardar en cualquier momento; el gasto solo se puede enviar con un recibo adjunto (acción «Archivo del recibo» en la lista).',
        'replace_hint' => 'Para sustituir el recibo, suba primero el nuevo y borre después el antiguo. Tras la aprobación ya no se puede borrar ningún recibo.',
        'required_present' => 'Esta categoría exige un recibo: ya está adjunto.',
    ],
    'title' => [
        'index' => 'Gastos',
        'create' => 'Registrar gasto',
        'edit' => 'Editar gasto',
        'inbox' => 'Aprobación de gastos',
        'category_index' => 'Categorías de gasto',
        'category_create' => 'Crear categoría de gasto',
        'category_edit' => 'Editar categoría de gasto',
    ],
    'intro' => [
        'category' => 'Las categorías de gasto agrupan los justificantes (p. ej. comidas, alojamiento, atenciones) y definen valores predeterminados como el tipo impositivo, la obligación de adjuntar un justificante y si el gasto es por defecto refacturable al cliente. El icono y el color definen la apariencia en listas e informes.',
    ],
    'field' => [
        'label' => 'Etiqueta',
        'slug' => 'Slug',
        'icon' => 'Icono (material symbol)',
        'color' => 'Color',
        'description' => 'Descripción',
        'sort' => 'Orden',
        'is_active' => 'Activo',
        'default_tax_rate' => 'Tipo impositivo (predeterminado, %)',
        'requires_receipt' => 'Justificante obligatorio',
        'default_billable' => 'Refacturable al cliente por defecto',
        'date' => 'Fecha del justificante',
        'category' => 'Categoría',
        'vendor' => 'Proveedor',
        'amount_gross' => 'Importe bruto',
        'amount_net' => 'Importe neto',
        'tax_rate' => 'Tipo impositivo (%)',
        'tax_amount' => 'Importe de impuesto',
        'currency' => 'Moneda',
        'payment_method' => 'Método de pago',
        'project' => 'Proyecto',
        'customer' => 'Cliente',
        'task' => 'Tarea',
        'billable' => 'Refacturable al cliente',
        'notes' => 'Notas',
        'status' => 'Estado',
        'attachments' => 'Justificantes',
        'reimbursement_reference' => 'Referencia de reembolso',
        'reject_reason' => 'Motivo de rechazo',
        'decided_at' => 'Decidido el',
        'reimbursed_at' => 'Reembolsado el',
    ],
    'action' => [
        'create_category' => 'Crear categoría',
        'create' => 'Registrar gasto',
        'submit' => 'Enviar para aprobación',
        'approve' => 'Aprobar',
        'reject' => 'Rechazar',
        'cancel' => 'Cancelar',
        'reimburse' => 'Marcar como reembolsado',
        'export' => 'Exportar CSV',
    ],
    'help' => [
        'color' => 'Define el color de acento para el icono, la insignia y los resaltados en las listas.',
        'gross_first' => 'Introduzca el importe bruto del justificante. El importe neto y el impuesto se calculan automáticamente.',
        'requires_receipt' => 'Si está activo, se requiere al menos un justificante (foto/PDF) al registrar.',
    ],
    'empty' => [
        'categories' => 'Aún no hay categorías de gasto.',
        'expenses' => 'Aún no hay gastos registrados.',
    ],
    'confirm' => [
        'delete_category' => '¿Eliminar realmente esta categoría de gasto?',
        'delete_expense' => '¿Eliminar realmente este gasto?',
    ],
];
