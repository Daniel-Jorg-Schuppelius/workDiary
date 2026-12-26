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
        'local' => 'Here only',
        'provider' => 'At the provider',
    ],

    'field' => [
        'name' => 'Name',
        'color' => 'Color',
        'kind' => 'Type',
        'categories' => 'Categories',
    ],

    'action' => [
        'categories' => 'Categories',
        'manage' => 'Manage categories',
        'favorite_folder' => 'Add folder to favorites',
        'unfavorite_folder' => 'Remove folder from favorites',
        'favorite_account' => 'Add mailbox to favorites',
        'unfavorite_account' => 'Remove mailbox from favorites',
        'save_search' => 'Save as search folder',
        'search_everywhere' => 'Search all content',
    ],

    'scope' => [
        'all_accounts' => 'All mailboxes',
        'all_folders' => 'All folders',
    ],

    'filter' => [
        'category' => 'Category',
        'any_category' => 'All categories',
    ],

    'shortcuts' => [
        'label' => 'Favorites and search folders',
        'unread' => ':count unread',
        'manage' => 'Manage search folders',
    ],

    'linked' => [
        'more' => '+:count more',
    ],

    'panel' => [
        'title' => 'Categories',
        'change' => 'Change',
    ],

    'assign' => [
        'title' => 'Assign categories',
        'submit' => 'Save',
        'group' => 'Categories of this mailbox',
        'hint' => 'Categories “At the provider” are also set in the provider’s mailbox and only apply once the provider confirms them.',
        'empty' => 'This mailbox has no categories yet.',
    ],

    'categories' => [
        'title' => 'Categories',
        'back' => 'Back to mailbox',
        'hint' => [
            'local' => 'Categories apply to this mailbox only and are visible to everyone who reads it. The provider of this mailbox does not support categories; they stay here.',
            'provider' => 'Categories apply to this mailbox only and are visible to everyone who reads it. Categories “At the provider” are kept in step with the provider and also appear in other programs; their name cannot be changed here.',
        ],
        'column' => [
            'name' => 'Category',
            'kind' => 'Type',
            'usage' => 'Messages',
            'actions' => 'Actions',
        ],
        'action' => [
            'add' => 'Add category',
            'edit' => 'Edit category :name',
            'delete' => 'Delete category :name',
            'delete_short' => 'Delete',
        ],
        'confirm' => [
            'delete' => 'Delete category “:name”? It will be removed from all messages.',
        ],
        'empty' => [
            'title' => 'No categories yet',
            'text' => 'Add categories to organize the messages of this mailbox.',
        ],
    ],

    'category' => [
        'create_title' => 'Add category',
        'edit_title' => 'Edit category',
        'submit' => 'Save',
        'group' => 'Category',
        'provider_name_hint' => 'The name comes from the provider and can only be changed there.',
        'kind_hint' => '“At the provider” also appears in other programs that read this mailbox.',
    ],

    'error' => [
        'name' => 'Please enter a name.',
        'duplicate' => 'A category with this name already exists in this mailbox.',
        'limit' => 'This mailbox has reached the maximum number of categories.',
        'provider_rename' => 'Provider categories can only be renamed at the provider.',
        'provider_unsupported' => 'The provider of this mailbox does not support categories.',
        'in_use' => 'The category is still set on messages at the provider. Please remove it there first.',
        'inactive' => 'The mailbox is paused or disconnected; provider categories cannot be changed right now.',
        'provider_unavailable' => 'The provider of this mailbox cannot be reached right now.',
        'gone' => 'The message is no longer available or you may no longer change it.',
        'provider' => 'The provider rejected the change: :error',
    ],

    'flash' => [
        'created' => 'Category added.',
        'updated' => 'Category saved.',
        'deleted' => 'Category deleted.',
        'assigned' => 'Categories saved.',
        'favorite_added' => 'Added to favorites.',
        'favorite_removed' => 'Removed from favorites.',
    ],

    'search' => [
        'label' => 'Emails',
    ],
];
