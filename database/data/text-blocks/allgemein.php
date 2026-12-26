<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : allgemein.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Textbausteine, die jede Branche brauchen kann (Feature 186, MVP-2013). Die Branchenprofile binden die Liste ein.
return [
    [
        'code' => 'angebot_einleitung',
        'name' => 'Angebot: Einleitung',
        'name_i18n' => ['en' => 'Quote: introduction', 'fr' => 'Devis : introduction', 'es' => 'Oferta: introducción', 'it' => 'Offerta: introduzione'],
        'slot' => 'intro',
        'documents' => ['quote'],
        'texts' => [
            'de' => "{{salutation}},\n\nvielen Dank für Ihre Anfrage. Gerne bieten wir Ihnen die folgenden Leistungen an:",
            'en' => "{{salutation}},\n\nThank you for your enquiry. We are pleased to offer you the following services:",
            'fr' => "{{salutation}},\n\nNous vous remercions de votre demande. Nous avons le plaisir de vous proposer les prestations suivantes :",
            'es' => "{{salutation}},\n\nMuchas gracias por su consulta. Nos complace ofrecerle los siguientes servicios:",
            'it' => "{{salutation}},\n\nLa ringraziamo per la Sua richiesta. Siamo lieti di offrirLe le seguenti prestazioni:",
        ],
    ],
    [
        'code' => 'angebot_zahlung',
        'name' => 'Zahlungsziel',
        'name_i18n' => ['en' => 'Payment terms', 'fr' => 'Délai de paiement', 'es' => 'Plazo de pago', 'it' => 'Termini di pagamento'],
        'slot' => 'terms',
        'documents' => ['quote', 'order_confirmation'],
        'texts' => [
            'de' => 'Die Rechnung ist innerhalb von {{payment_terms_days}} Tagen nach Rechnungsdatum ohne Abzug zahlbar.',
            'en' => 'The invoice is payable within {{payment_terms_days}} days of the invoice date without deduction.',
            'fr' => 'La facture est payable sans escompte dans un délai de {{payment_terms_days}} jours à compter de la date de facturation.',
            'es' => 'La factura es pagadera sin deducción en un plazo de {{payment_terms_days}} días a partir de la fecha de factura.',
            'it' => 'La fattura è pagabile senza detrazioni entro {{payment_terms_days}} giorni dalla data della fattura.',
        ],
    ],
    [
        'code' => 'angebot_schluss',
        'name' => 'Angebot: Schluss',
        'name_i18n' => ['en' => 'Quote: closing', 'fr' => 'Devis : conclusion', 'es' => 'Oferta: cierre', 'it' => 'Offerta: chiusura'],
        'slot' => 'closing',
        'documents' => ['quote'],
        'texts' => [
            'de' => 'Haben Sie Fragen zum Angebot? Rufen Sie uns gerne an. Wir freuen uns auf Ihren Auftrag.',
            'en' => 'Do you have any questions about this quote? Please feel free to call us. We look forward to your order.',
            'fr' => 'Vous avez des questions sur ce devis ? N’hésitez pas à nous appeler. Nous nous réjouissons de votre commande.',
            'es' => '¿Tiene alguna pregunta sobre la oferta? No dude en llamarnos. Quedamos a la espera de su pedido.',
            'it' => 'Ha domande sull’offerta? Ci chiami pure. Saremo lieti di ricevere il Suo ordine.',
        ],
    ],
    [
        'code' => 'angebot_nachfassen',
        'name' => 'Angebot: Nachfassen',
        'name_i18n' => ['en' => 'Quote: follow-up', 'fr' => 'Devis : relance', 'es' => 'Oferta: seguimiento', 'it' => 'Offerta: follow-up'],
        'slot' => 'follow_up',
        'documents' => ['quote'],
        'texts' => [
            'de' => 'vor Kurzem haben wir Ihnen unser Angebot {{document_number}} gesendet. Haben Sie noch Fragen oder Wünsche dazu? Wir passen das Angebot gerne an.',
            'en' => 'We recently sent you our quote {{document_number}}. Do you have any questions or requests? We will gladly adapt the quote.',
            'fr' => 'Nous vous avons récemment envoyé notre devis {{document_number}}. Avez-vous des questions ou des souhaits ? Nous l’adapterons volontiers.',
            'es' => 'Hace poco le enviamos nuestra oferta {{document_number}}. ¿Tiene preguntas o deseos al respecto? La adaptaremos con gusto.',
            'it' => 'Di recente Le abbiamo inviato la nostra offerta {{document_number}}. Ha domande o richieste? Saremo lieti di adattarla.',
        ],
    ],
    [
        'code' => 'auftragsbestaetigung_einleitung',
        'name' => 'Auftragsbestätigung: Einleitung',
        'name_i18n' => ['en' => 'Order confirmation: introduction', 'fr' => 'Confirmation de commande : introduction', 'es' => 'Confirmación de pedido: introducción', 'it' => 'Conferma d’ordine: introduzione'],
        'slot' => 'intro',
        'documents' => ['order_confirmation'],
        'texts' => [
            'de' => "{{salutation}},\n\nvielen Dank für Ihren Auftrag. Wir bestätigen Ihnen die folgenden Positionen:",
            'en' => "{{salutation}},\n\nThank you for your order. We confirm the following items:",
            'fr' => "{{salutation}},\n\nNous vous remercions de votre commande. Nous vous confirmons les positions suivantes :",
            'es' => "{{salutation}},\n\nMuchas gracias por su pedido. Le confirmamos las siguientes posiciones:",
            'it' => "{{salutation}},\n\nLa ringraziamo per il Suo ordine. Le confermiamo le seguenti posizioni:",
        ],
    ],
    [
        'code' => 'lieferschein_pruefung',
        'name' => 'Lieferschein: Ware prüfen',
        'name_i18n' => ['en' => 'Delivery note: check goods', 'fr' => 'Bon de livraison : contrôler la marchandise', 'es' => 'Albarán: comprobar la mercancía', 'it' => 'Bolla di consegna: controllare la merce'],
        'slot' => 'closing',
        'documents' => ['delivery_note'],
        'texts' => [
            'de' => 'Bitte prüfen Sie die Lieferung und melden Sie uns Abweichungen oder Schäden möglichst bald.',
            'en' => 'Please check the delivery and report any discrepancies or damage to us as soon as possible.',
            'fr' => 'Veuillez contrôler la livraison et nous signaler au plus vite tout écart ou dommage.',
            'es' => 'Compruebe la entrega y comuníquenos lo antes posible cualquier diferencia o daño.',
            'it' => 'La preghiamo di controllare la consegna e di segnalarci al più presto differenze o danni.',
        ],
    ],
    [
        'code' => 'rechnung_einleitung',
        'name' => 'Rechnung: Einleitung',
        'name_i18n' => ['en' => 'Invoice: introduction', 'fr' => 'Facture : introduction', 'es' => 'Factura: introducción', 'it' => 'Fattura: introduzione'],
        'slot' => 'intro',
        'documents' => ['invoice'],
        'texts' => [
            'de' => "{{salutation}},\n\nfür unsere Leistungen berechnen wir Ihnen:",
            'en' => "{{salutation}},\n\nFor our services, we invoice you as follows:",
            'fr' => "{{salutation}},\n\nPour nos prestations, nous vous facturons :",
            'es' => "{{salutation}},\n\nPor nuestros servicios le facturamos:",
            'it' => "{{salutation}},\n\nPer le nostre prestazioni Le fatturiamo:",
        ],
    ],
    [
        'code' => 'rechnung_zeitraum',
        'name' => 'Rechnung: Leistungszeitraum',
        'name_i18n' => ['en' => 'Invoice: service period', 'fr' => 'Facture : période de prestation', 'es' => 'Factura: período de servicio', 'it' => 'Fattura: periodo di prestazione'],
        'slot' => 'intro',
        'documents' => ['invoice'],
        'texts' => [
            'de' => "{{salutation}},\n\nfür unsere Leistungen im Zeitraum {{service_period}} berechnen wir Ihnen:",
            'en' => "{{salutation}},\n\nFor our services in the period {{service_period}}, we invoice you as follows:",
            'fr' => "{{salutation}},\n\nPour nos prestations de la période {{service_period}}, nous vous facturons :",
            'es' => "{{salutation}},\n\nPor nuestros servicios en el período {{service_period}} le facturamos:",
            'it' => "{{salutation}},\n\nPer le nostre prestazioni nel periodo {{service_period}} Le fatturiamo:",
        ],
    ],
    [
        'code' => 'rechnung_schluss',
        'name' => 'Rechnung: Schluss',
        'name_i18n' => ['en' => 'Invoice: closing', 'fr' => 'Facture : conclusion', 'es' => 'Factura: cierre', 'it' => 'Fattura: chiusura'],
        'slot' => 'closing',
        'documents' => ['invoice'],
        'texts' => [
            'de' => 'Bitte überweisen Sie den Betrag bis zum {{due_date}}. Vielen Dank für Ihr Vertrauen.',
            'en' => 'Please transfer the amount by {{due_date}}. Thank you for your trust.',
            'fr' => 'Veuillez virer le montant avant le {{due_date}}. Nous vous remercions de votre confiance.',
            'es' => 'Le rogamos que transfiera el importe antes del {{due_date}}. Muchas gracias por su confianza.',
            'it' => 'La preghiamo di bonificare l’importo entro il {{due_date}}. Grazie per la fiducia.',
        ],
    ],
    [
        'code' => 'mahnung_stufe_1',
        'name' => 'Zahlungserinnerung',
        'name_i18n' => ['en' => 'Payment reminder', 'fr' => 'Rappel de paiement', 'es' => 'Recordatorio de pago', 'it' => 'Sollecito di pagamento'],
        'slot' => 'intro',
        'documents' => ['dunning'],
        'dunning_level' => 1,
        'texts' => [
            'de' => "{{salutation}},\n\nsicher haben Sie die Rechnung {{invoice_number}} vom {{invoice_date}} übersehen. Bitte überweisen Sie den offenen Betrag bis zum {{pay_until}}.",
            'en' => "{{salutation}},\n\nYou have probably overlooked invoice {{invoice_number}} of {{invoice_date}}. Please transfer the outstanding amount by {{pay_until}}.",
            'fr' => "{{salutation}},\n\nLa facture {{invoice_number}} du {{invoice_date}} vous a sans doute échappé. Veuillez régler le montant dû avant le {{pay_until}}.",
            'es' => "{{salutation}},\n\nSeguramente ha pasado por alto la factura {{invoice_number}} del {{invoice_date}}. Le rogamos que transfiera el importe pendiente antes del {{pay_until}}.",
            'it' => "{{salutation}},\n\nProbabilmente Le è sfuggita la fattura {{invoice_number}} del {{invoice_date}}. La preghiamo di saldare l’importo aperto entro il {{pay_until}}.",
        ],
    ],
    [
        'code' => 'mahnung_stufe_2',
        'name' => 'Mahnung Stufe 2',
        'name_i18n' => ['en' => 'Dunning level 2', 'fr' => 'Relance niveau 2', 'es' => 'Reclamación nivel 2', 'it' => 'Sollecito livello 2'],
        'slot' => 'intro',
        'documents' => ['dunning'],
        'dunning_level' => 2,
        'texts' => [
            'de' => "{{salutation}},\n\nauf unsere Zahlungserinnerung zur Rechnung {{invoice_number}} haben wir keinen Zahlungseingang festgestellt. Bitte zahlen Sie {{claim_total}} {{currency}} bis zum {{pay_until}}.",
            'en' => "{{salutation}},\n\nWe have not received any payment following our reminder for invoice {{invoice_number}}. Please pay {{claim_total}} {{currency}} by {{pay_until}}.",
            'fr' => "{{salutation}},\n\nMalgré notre rappel concernant la facture {{invoice_number}}, nous n’avons constaté aucun paiement. Veuillez régler {{claim_total}} {{currency}} avant le {{pay_until}}.",
            'es' => "{{salutation}},\n\nTras nuestro recordatorio de la factura {{invoice_number}} no hemos recibido ningún pago. Le rogamos que abone {{claim_total}} {{currency}} antes del {{pay_until}}.",
            'it' => "{{salutation}},\n\nNonostante il nostro sollecito per la fattura {{invoice_number}} non risulta alcun pagamento. La preghiamo di versare {{claim_total}} {{currency}} entro il {{pay_until}}.",
        ],
    ],
    [
        'code' => 'mahnung_stufe_3',
        'name' => 'Letzte Mahnung',
        'name_i18n' => ['en' => 'Final reminder', 'fr' => 'Dernière relance', 'es' => 'Última reclamación', 'it' => 'Ultimo sollecito'],
        'slot' => 'intro',
        'documents' => ['dunning'],
        'dunning_level' => 3,
        'texts' => [
            'de' => "{{salutation}},\n\ndie Rechnung {{invoice_number}} ist trotz mehrfacher Aufforderung offen. Wir setzen Ihnen eine letzte Frist bis zum {{pay_until}}. Geht der Betrag von {{claim_total}} {{currency}} bis dahin nicht ein, leiten wir rechtliche Schritte ein.",
            'en' => "{{salutation}},\n\nInvoice {{invoice_number}} is still outstanding despite several requests. We set you a final deadline of {{pay_until}}. If we do not receive {{claim_total}} {{currency}} by then, we will take legal action.",
            'fr' => "{{salutation}},\n\nLa facture {{invoice_number}} reste impayée malgré plusieurs demandes. Nous vous fixons un dernier délai au {{pay_until}}. Sans réception de {{claim_total}} {{currency}} d’ici là, nous engagerons une procédure judiciaire.",
            'es' => "{{salutation}},\n\nLa factura {{invoice_number}} sigue pendiente a pesar de varios requerimientos. Le fijamos un último plazo hasta el {{pay_until}}. Si no recibimos {{claim_total}} {{currency}} para entonces, emprenderemos acciones legales.",
            'it' => "{{salutation}},\n\nLa fattura {{invoice_number}} è ancora aperta nonostante più solleciti. Le fissiamo un ultimo termine al {{pay_until}}. Se entro tale data non riceveremo {{claim_total}} {{currency}}, avvieremo le vie legali.",
        ],
    ],
    // Phase 206: Unterlagen/Parken (Feature 211, MVP-2050/2051) — die Erinnerung nennt bewusst keine Frist.
    [
        'code' => 'unterlagen_anfordern',
        'name' => 'Unterlagen anfordern',
        'name_i18n' => ['en' => 'Request documents', 'fr' => 'Demander des documents', 'es' => 'Solicitar documentos', 'it' => 'Richiedere documenti'],
        'slot' => 'mail',
        'documents' => ['document_request'],
        'texts' => [
            'de' => "{{salutation}},\n\nfür {{order_title}} benötigen wir noch die folgenden Unterlagen:\n\n{{document_list}}\n\nSie können sie uns einfach als Antwort auf diese Mail senden. Vielen Dank!",
            'en' => "{{salutation}},\n\nFor {{order_title}} we still need the following documents:\n\n{{document_list}}\n\nYou can simply send them to us as a reply to this email. Thank you!",
            'fr' => "{{salutation}},\n\nPour {{order_title}}, il nous manque encore les documents suivants :\n\n{{document_list}}\n\nVous pouvez simplement nous les envoyer en réponse à cet e-mail. Merci beaucoup !",
            'es' => "{{salutation}},\n\npara {{order_title}} todavía necesitamos los siguientes documentos:\n\n{{document_list}}\n\nPuede enviárnoslos simplemente como respuesta a este correo. ¡Muchas gracias!",
            'it' => "{{salutation}},\n\nper {{order_title}} abbiamo ancora bisogno dei seguenti documenti:\n\n{{document_list}}\n\nPuò inviarceli semplicemente rispondendo a questa e-mail. Grazie mille!",
        ],
    ],
    [
        'code' => 'unterlagen_erinnern',
        'name' => 'Freundlich an Unterlagen erinnern',
        'name_i18n' => ['en' => 'Friendly document reminder', 'fr' => 'Rappel amical pour documents', 'es' => 'Recordatorio amable de documentos', 'it' => 'Promemoria cortese per documenti'],
        'slot' => 'mail',
        'documents' => ['document_reminder'],
        'texts' => [
            'de' => "{{salutation}},\n\nwir möchten Sie freundlich an die noch offenen Unterlagen erinnern:\n\n{{document_list}}\n\nFalls Sie sie schon gesendet haben, betrachten Sie diese Mail bitte als gegenstandslos.",
            'en' => "{{salutation}},\n\nWe would like to kindly remind you of the documents still outstanding:\n\n{{document_list}}\n\nIf you have already sent them, please disregard this email.",
            'fr' => "{{salutation}},\n\nNous nous permettons de vous rappeler les documents encore manquants :\n\n{{document_list}}\n\nSi vous les avez déjà envoyés, veuillez ne pas tenir compte de cet e-mail.",
            'es' => "{{salutation}},\n\nnos permitimos recordarle amablemente los documentos que aún faltan:\n\n{{document_list}}\n\nSi ya nos los ha enviado, le rogamos que ignore este correo.",
            'it' => "{{salutation}},\n\ndesideriamo ricordarLe cortesemente i documenti ancora mancanti:\n\n{{document_list}}\n\nSe li ha già inviati, La preghiamo di non considerare questa e-mail.",
        ],
    ],
];
