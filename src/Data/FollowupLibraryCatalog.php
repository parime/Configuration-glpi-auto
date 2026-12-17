<?php

/**
 * -------------------------------------------------------------------------
 * Configuration GLPI Auto plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/Configuration-glpi-auto
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Configurationglpiauto\Data;

use GlpiPlugin\Configurationglpiauto\TemplateGreeting;

/**
 * Données seules de `FollowupLibraryBuilder` : les gabarits de suivi et leurs traductions (#529).
 * Aucune logique ici : la création des gabarits, les icônes et les traductions restent dans le
 * builder. Fichier exclu de la détection de duplication (voir `sonar-project.properties`).
 */
final class FollowupLibraryCatalog
{
    private const GREETING = TemplateGreeting::FR;

    private const GREETING_EN = TemplateGreeting::EN;

    private const GREETING_DE = TemplateGreeting::DE;

    private const GREETING_IT = TemplateGreeting::IT;

    private const GREETING_ES = TemplateGreeting::ES;

    private const GREETING_PT = TemplateGreeting::PT;

    public const TEMPLATES = [
        [
            'name' => 'Relance : informations complémentaires demandées',
            'icon' => '❓',
            'content' => self::GREETING . "\n\nNous avons besoin d'informations complémentaires pour avancer sur votre demande :\n- \n\nMerci de nous répondre dans les meilleurs délais.\n\nCordialement,",
            'translations' => [
                'en_GB' => self::GREETING_EN . "\n\nWe need additional information to move forward with your request:\n- \n\nPlease reply as soon as possible.\n\nKind regards,",
                'de_DE' => self::GREETING_DE . "\n\nWir benötigen weitere Informationen, um mit Ihrer Anfrage fortzufahren:\n- \n\nBitte antworten Sie so schnell wie möglich.\n\nMit freundlichen Grüßen,",
                'it_IT' => self::GREETING_IT . "\n\nAbbiamo bisogno di ulteriori informazioni per procedere con la vostra richiesta:\n- \n\nVi preghiamo di rispondere il prima possibile.\n\nCordiali saluti,",
                'es_ES' => self::GREETING_ES . "\n\nNecesitamos información adicional para avanzar con su solicitud:\n- \n\nLe rogamos que responda lo antes posible.\n\nAtentamente,",
                'pt_BR' => self::GREETING_PT . "\n\nPrecisamos de informações adicionais para avançar com sua solicitação:\n- \n\nPedimos que responda o mais breve possível.\n\nAtenciosamente,",
            ],
        ],
        [
            'name' => 'Notification: commande ou livraison en cours',
            'icon' => '📦',
            'content' => self::GREETING . "\n\nVotre demande est en cours de traitement. Nous attendons la livraison du matériel/logiciel nécessaire et vous tiendrons informé dès réception.\n\nCordialement,",
            'translations' => [
                'en_GB' => self::GREETING_EN . "\n\nYour request is being processed. We are awaiting delivery of the necessary hardware/software and will keep you informed upon receipt.\n\nKind regards,",
                'de_DE' => self::GREETING_DE . "\n\nIhre Anfrage wird bearbeitet. Wir warten auf die Lieferung der benötigten Hardware/Software und halten Sie nach Erhalt auf dem Laufenden.\n\nMit freundlichen Grüßen,",
                'it_IT' => self::GREETING_IT . "\n\nLa vostra richiesta è in corso di elaborazione. Siamo in attesa della consegna dell'hardware/software necessario e vi terremo informati al ricevimento.\n\nCordiali saluti,",
                'es_ES' => self::GREETING_ES . "\n\nSu solicitud está siendo procesada. Estamos a la espera de la entrega del hardware/software necesario y le mantendremos informado en cuanto lo recibamos.\n\nAtentamente,",
                'pt_BR' => self::GREETING_PT . "\n\nSua solicitação está sendo processada. Estamos aguardando a entrega do hardware/software necessário e manteremos você informado assim que for recebido.\n\nAtenciosamente,",
            ],
        ],
        [
            'name' => 'Notification: escalade fournisseur',
            'icon' => '🪜',
            'content' => self::GREETING . "\n\nVotre ticket a été transmis à notre fournisseur/éditeur pour analyse. Nous reviendrons vers vous dès que nous aurons un retour.\n\nCordialement,",
            'translations' => [
                'en_GB' => self::GREETING_EN . "\n\nYour ticket has been forwarded to our supplier/vendor for analysis. We will get back to you as soon as we receive a response.\n\nKind regards,",
                'de_DE' => self::GREETING_DE . "\n\nIhr Ticket wurde zur Analyse an unseren Lieferanten/Hersteller weitergeleitet. Wir melden uns bei Ihnen, sobald wir eine Rückmeldung erhalten.\n\nMit freundlichen Grüßen,",
                'it_IT' => self::GREETING_IT . "\n\nIl vostro ticket è stato inoltrato al nostro fornitore/editore per l'analisi. Vi ricontatteremo non appena avremo una risposta.\n\nCordiali saluti,",
                'es_ES' => self::GREETING_ES . "\n\nSu ticket ha sido remitido a nuestro proveedor/editor para su análisis. Nos pondremos en contacto con usted en cuanto tengamos una respuesta.\n\nAtentamente,",
                'pt_BR' => self::GREETING_PT . "\n\nSeu chamado foi encaminhado ao nosso fornecedor/fabricante para análise. Entraremos em contato assim que tivermos um retorno.\n\nAtenciosamente,",
            ],
        ],
        [
            'name' => 'Notification : intervention planifiée',
            'icon' => '🗓️',
            'content' => self::GREETING . "\n\nUne intervention est planifiée pour résoudre votre demande. Merci de vous assurer de votre disponibilité à la date convenue.\n\nCordialement,",
            'translations' => [
                'en_GB' => self::GREETING_EN . "\n\nAn intervention has been scheduled to resolve your request. Please make sure you are available on the agreed date.\n\nKind regards,",
                'de_DE' => self::GREETING_DE . "\n\nEin Einsatz zur Lösung Ihrer Anfrage ist geplant. Bitte stellen Sie sicher, dass Sie am vereinbarten Termin verfügbar sind.\n\nMit freundlichen Grüßen,",
                'it_IT' => self::GREETING_IT . "\n\nÈ stato programmato un intervento per risolvere la vostra richiesta. Vi preghiamo di assicurarvi di essere disponibili alla data concordata.\n\nCordiali saluti,",
                'es_ES' => self::GREETING_ES . "\n\nSe ha programado una intervención para resolver su solicitud. Le rogamos que se asegure de estar disponible en la fecha acordada.\n\nAtentamente,",
                'pt_BR' => self::GREETING_PT . "\n\nUma intervenção foi programada para resolver sua solicitação. Pedimos que confirme sua disponibilidade na data combinada.\n\nAtenciosamente,",
            ],
        ],
        [
            'name' => 'Notification: validation en cours',
            'icon' => '✅',
            'content' => self::GREETING . "\n\nVotre demande nécessite une validation avant de pouvoir être traitée. Nous vous informerons dès qu'elle aura été obtenue.\n\nCordialement,",
            'translations' => [
                'en_GB' => self::GREETING_EN . "\n\nYour request requires approval before it can be processed. We will inform you as soon as it has been obtained.\n\nKind regards,",
                'de_DE' => self::GREETING_DE . "\n\nIhre Anfrage erfordert eine Freigabe, bevor sie bearbeitet werden kann. Wir informieren Sie, sobald diese vorliegt.\n\nMit freundlichen Grüßen,",
                'it_IT' => self::GREETING_IT . "\n\nLa vostra richiesta necessita di un'approvazione prima di poter essere elaborata. Vi informeremo non appena sarà stata ottenuta.\n\nCordiali saluti,",
                'es_ES' => self::GREETING_ES . "\n\nSu solicitud requiere una aprobación antes de poder ser tramitada. Le informaremos en cuanto la hayamos obtenido.\n\nAtentamente,",
                'pt_BR' => self::GREETING_PT . "\n\nSua solicitação requer uma aprovação antes de poder ser processada. Iremos informá-lo assim que ela for obtida.\n\nAtenciosamente,",
            ],
        ],
    ];
}
