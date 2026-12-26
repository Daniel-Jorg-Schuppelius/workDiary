<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_organize.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'kind' => [
        'local' => 'Solo aquí',
        'provider' => 'En el proveedor',
    ],

    'field' => [
        'name' => 'Nombre',
        'color' => 'Color',
        'kind' => 'Tipo',
        'categories' => 'Categorías',
    ],

    'action' => [
        'categories' => 'Categorías',
        'manage' => 'Gestionar categorías',
        'favorite_folder' => 'Añadir carpeta a favoritos',
        'unfavorite_folder' => 'Quitar carpeta de favoritos',
        'favorite_account' => 'Añadir buzón a favoritos',
        'unfavorite_account' => 'Quitar buzón de favoritos',
        'save_search' => 'Guardar como carpeta de búsqueda',
        'search_everywhere' => 'Buscar en todo el contenido',
    ],

    'scope' => [
        'all_accounts' => 'Todos los buzones',
        'all_folders' => 'Todas las carpetas',
    ],

    'filter' => [
        'category' => 'Categoría',
        'any_category' => 'Todas las categorías',
    ],

    'shortcuts' => [
        'label' => 'Favoritos y carpetas de búsqueda',
        'unread' => ':count sin leer',
        'manage' => 'Gestionar carpetas de búsqueda',
    ],

    'linked' => [
        'more' => '+:count más',
    ],

    'panel' => [
        'title' => 'Categorías',
        'change' => 'Cambiar',
    ],

    'assign' => [
        'title' => 'Asignar categorías',
        'submit' => 'Guardar',
        'group' => 'Categorías de este buzón',
        'hint' => 'Las categorías «En el proveedor» también se establecen en el buzón del proveedor y solo se aplican cuando este las confirma.',
        'empty' => 'Este buzón todavía no tiene categorías.',
    ],

    'categories' => [
        'title' => 'Categorías',
        'back' => 'Volver al buzón',
        'hint' => [
            'local' => 'Las categorías solo valen para este buzón y las ven todas las personas que lo leen. El proveedor de este buzón no admite categorías; se quedan aquí.',
            'provider' => 'Las categorías solo valen para este buzón y las ven todas las personas que lo leen. Las categorías «En el proveedor» se sincronizan con él y aparecen también en otros programas; su nombre no se puede cambiar aquí.',
        ],
        'column' => [
            'name' => 'Categoría',
            'kind' => 'Tipo',
            'usage' => 'Mensajes',
            'actions' => 'Acciones',
        ],
        'action' => [
            'add' => 'Añadir categoría',
            'edit' => 'Editar categoría :name',
            'delete' => 'Eliminar categoría :name',
            'delete_short' => 'Eliminar',
        ],
        'confirm' => [
            'delete' => '¿Eliminar la categoría «:name»? Se quitará de todos los mensajes.',
        ],
        'empty' => [
            'title' => 'Todavía no hay categorías',
            'text' => 'Añada categorías para ordenar los mensajes de este buzón.',
        ],
    ],

    'category' => [
        'create_title' => 'Añadir categoría',
        'edit_title' => 'Editar categoría',
        'submit' => 'Guardar',
        'group' => 'Categoría',
        'provider_name_hint' => 'El nombre procede del proveedor y solo se puede cambiar allí.',
        'kind_hint' => '«En el proveedor» aparece también en otros programas que leen este buzón.',
    ],

    'error' => [
        'name' => 'Indique un nombre.',
        'duplicate' => 'Ya existe una categoría con este nombre en este buzón.',
        'limit' => 'Este buzón ha alcanzado el número máximo de categorías.',
        'provider_rename' => 'Las categorías del proveedor solo se pueden renombrar en el proveedor.',
        'provider_unsupported' => 'El proveedor de este buzón no admite categorías.',
        'in_use' => 'La categoría sigue asignada a mensajes en el proveedor. Quítela allí primero.',
        'inactive' => 'El buzón está en pausa o desconectado; ahora no se pueden cambiar las categorías del proveedor.',
        'provider_unavailable' => 'El proveedor de este buzón no está disponible en este momento.',
        'gone' => 'El mensaje ya no está disponible o usted ya no puede modificarlo.',
        'provider' => 'El proveedor rechazó el cambio: :error',
    ],

    'flash' => [
        'created' => 'Categoría añadida.',
        'updated' => 'Categoría guardada.',
        'deleted' => 'Categoría eliminada.',
        'assigned' => 'Categorías guardadas.',
        'favorite_added' => 'Añadido a favoritos.',
        'favorite_removed' => 'Quitado de favoritos.',
    ],

    'search' => [
        'label' => 'Correos',
    ],
];
