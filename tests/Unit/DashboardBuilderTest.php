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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\DashboardBuilder;
use PHPUnit\Framework\TestCase;

/**
 * #529 : les cartes du tableau de bord ITIL, décrites par une table compacte, donnent exactement
 * les éléments écrits à la main auparavant (la création réelle est couverte par le test
 * d'intégration du même nom).
 */
final class DashboardBuilderTest extends TestCase
{
    public function testItemsAreTheFiveCardsPreviouslyWrittenByHand(): void
    {
        $this->assertSame([
            [
                'gridstack_id' => 'cga-itil-1',
                'card_id' => 'bn_count_tickets_late',
                'x' => 0, 'y' => 0, 'width' => 3, 'height' => 2,
                'card_options' => [],
            ],
            [
                'gridstack_id' => 'cga-itil-2',
                'card_id' => 'ticket_evolution',
                'x' => 3, 'y' => 0, 'width' => 12, 'height' => 6,
                'card_options' => [],
            ],
            [
                'gridstack_id' => 'cga-itil-3',
                'card_id' => 'top_ticket_ITILCategory',
                'x' => 15, 'y' => 0, 'width' => 6, 'height' => 6,
                'card_options' => [],
            ],
            [
                'gridstack_id' => 'cga-itil-4',
                'card_id' => 'bn_count_tickets_expired_by_tech',
                'x' => 0, 'y' => 6, 'width' => 12, 'height' => 4,
                'card_options' => [],
            ],
            [
                'gridstack_id' => 'cga-itil-5',
                'card_id' => 'bn_count_tickets_expired_by_tech_group',
                'x' => 12, 'y' => 6, 'width' => 12, 'height' => 4,
                'card_options' => [],
            ],
        ], DashboardBuilder::items());
    }
}
