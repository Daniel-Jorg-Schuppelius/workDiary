<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactAreaCockpitPanel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\Cockpit;

use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Cockpit\Contracts\CockpitPanel;
use App\Services\Contacts\ContactAreas;
use App\Services\Stammdaten\ContactPersons;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Ansprechpartner je Bereich am Cockpit von Kunde und Lieferant (Feature 217,
 * MVP-2066): je aktivem Bereich, wer eine Mail dieses Bereichs bekäme —
 * dieselbe Wahl wie beim Versand, mit Rückfall auf den Hauptkontakt. Ohne
 * Bereiche in der Organisation bleibt das Panel weg.
 */
final class ContactAreaCockpitPanel implements CockpitPanel {
    public function __construct(private readonly ContactAreas $areas) {}

    public function order(): int {
        return 15;
    }

    public function supports(Model $subject): bool {
        return $subject instanceof Customer || $subject instanceof Supplier;
    }

    public function render(Model $subject, User $viewer): ?View {
        if ((! $subject instanceof Customer && ! $subject instanceof Supplier)
            || (int) $subject->organization_id !== (int) $viewer->organization_id
            || ! Gate::forUser($viewer)->allows('view', $subject)) {
            return null;
        }
        $areas = $this->areas->active((int) $subject->organization_id);
        if ($areas->isEmpty()) {
            return null;
        }

        $rows = [];
        foreach ($areas as $area) {
            $recipient = ContactPersons::recipientFor($subject, $area->key);
            $name = $recipient !== null ? ContactPersons::displayName($recipient) : '';
            $rows[] = [
                'title' => $area->label,
                'url' => null,
                'subtitle' => $recipient !== null ? trim($name . ' · ' . $recipient['email'], ' ·') : (string) __('contact_areas.cockpit.none'),
                'badge' => $recipient !== null && $recipient['area'] === null ? (string) __('contact_areas.cockpit.fallback') : null,
                'tone' => 'ghost',
                'date' => null,
            ];
        }

        return view('cockpit._list', [
            'id' => 'cockpit-contact-areas',
            'title' => __('contact_areas.cockpit.title'),
            'icon' => 'contacts',
            'count' => count($rows),
            'rows' => $rows,
        ]);
    }
}
