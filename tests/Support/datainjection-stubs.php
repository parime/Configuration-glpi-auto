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

/**
 * Doublures du plugin Data Injection, que la CI n'installe pas : mêmes classes, mêmes noms et même
 * comportement sur les seuls points utilisés (étape remise à 2 à la création, options importables),
 * relevés dans le code public du plugin (https://github.com/pluginsGLPI/datainjection, 2.15.13 et
 * 2.17.0). Jamais chargées quand le vrai plugin est actif : le test s'exécute alors contre lui.
 */
class PluginDatainjectionModel extends CommonDBTM
{
    public const READY_TO_USE_STEP = 5;

    public static function canCreate(): bool
    {
        return (bool) Session::haveRight('plugin_datainjection_model', CREATE);
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight('plugin_datainjection_model', READ);
    }

    public function prepareInputForAdd($input)
    {
        $input['step'] = 2;

        return $input;
    }
}

class PluginDatainjectionMapping extends CommonDBTM
{
}

class PluginDatainjectionCommonInjectionLib
{
    public static function getInjectionClassInstance(string $itemtype): object
    {
        return new class ($itemtype) {
            public function __construct(private readonly string $itemtype) {}

            /**
             * @return array<int, array{linkfield?: string, injectable: int}>
             */
            public function getOptions(string $primaryType = ''): array
            {
                $fields = match ($this->itemtype) {
                    'Supplier'         => ['name', 'suppliertypes_id', 'address', 'postcode', 'town', 'country', 'phonenumber', 'email', 'website', 'registration_number', 'comment'],
                    'Contact'          => ['name', 'firstname', 'phone', 'mobile', 'email', 'comment'],
                    'Contact_Supplier' => $primaryType === 'Contact' ? ['suppliers_id'] : [],
                    // Version imaginaire qui n'importe plus le numéro de série : aucun modèle proposé.
                    'Phone'            => ['name'],
                    default            => ['name', 'serial', 'otherserial', 'manufacturers_id', 'states_id', 'locations_id', 'users_id', 'comment'],
                };
                $options = array_map(static fn (string $field): array => ['linkfield' => $field, 'injectable' => 1], $fields);
                $options[] = ['linkfield' => 'date_mod', 'injectable' => 0];
                $options[] = ['injectable' => 1];

                return $options;
            }
        };
    }
}
