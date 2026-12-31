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

namespace GlpiPlugin\Configurationglpiauto\Knowledge;

/**
 * Issue #349 : arbre d'un parcours guidé, sans accès à la base ni à GLPI. Une étape est une question, ou
 * une fin (article, formulaire, message). Chaque étape porte la réponse qui y mène depuis sa question ; la
 * première question n'en a pas. L'ordre des réponses est celui de la liste.
 *
 * @phpstan-type Step array{id: int, parent: int, answer: string, kind: string, text: string, items_id: int}
 */
final class GuideTree
{
    public const QUESTION = 'question';
    public const ARTICLE = 'article';
    public const FORM = 'form';
    public const MESSAGE = 'message';

    public const KINDS = [self::QUESTION, self::ARTICLE, self::FORM, self::MESSAGE];

    public const MAX_STEPS = 200;
    public const MAX_ANSWER = 150;
    public const MAX_TEXT = 2000;

    /** Problèmes qui empêchent la publication. */
    public const NO_ANSWER = 'no_answer';
    public const NO_TARGET = 'no_target';
    public const NO_TEXT = 'no_text';

    /** @var array<int, Step> */
    private array $steps = [];

    /**
     * Arbre lu en base : toute étape mal formée, orpheline ou prise dans une boucle est ignorée.
     */
    public static function decode(?string $json): self
    {
        $tree = new self();
        $rows = json_decode((string) $json, true);
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
            $parent = is_array($row) ? (int) ($row['parent'] ?? 0) : 0;
            if ($id <= 0 || isset($tree->steps[$id]) || ($tree->steps === []) !== ($parent === 0)) {
                continue;
            }
            // Un parent est toujours écrit avant ses réponses : pas de boucle possible.
            if ($parent > 0 && ($tree->steps[$parent]['kind'] ?? '') !== self::QUESTION) {
                continue;
            }
            $tree->steps[$id] = ['id' => $id, 'parent' => $parent] + self::content($row);
        }

        return $tree;
    }

    public function encode(): string
    {
        // Parents avant leurs réponses (decode() l'exige), réponses dans leur ordre.
        $ordered = [];
        $queue = $this->children(0);
        while ($queue !== []) {
            $step = array_shift($queue);
            $ordered[] = $step;
            array_push($queue, ...$this->children($step['id']));
        }

        return (string) json_encode($ordered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{answer: string, kind: string, text: string, items_id: int}
     */
    private static function content(array $input): array
    {
        $kind = in_array($input['kind'] ?? '', self::KINDS, true) ? $input['kind'] : self::QUESTION;
        $target = in_array($kind, [self::ARTICLE, self::FORM], true);

        return [
            'answer'   => self::line($input['answer'] ?? ''),
            'kind'     => $kind,
            'text'     => self::text($input['text'] ?? ''),
            'items_id' => $target ? max(0, (int) ($input['items_id'] ?? 0)) : 0,
        ];
    }

    private static function text(mixed $value): string
    {
        $text = is_scalar($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : '';

        return mb_substr($text, 0, self::MAX_TEXT);
    }

    private static function line(mixed $value): string
    {
        return mb_substr((string) preg_replace('/\s+/u', ' ', self::text($value)), 0, self::MAX_ANSWER);
    }

    /** @return Step|null */
    public function root(): ?array
    {
        return $this->children(0)[0] ?? null;
    }

    /** @return Step|null */
    public function get(int $id): ?array
    {
        return $this->steps[$id] ?? null;
    }

    /** @return list<Step> */
    public function children(int $id): array
    {
        return array_values(array_filter($this->steps, static fn (array $step): bool => $step['parent'] === $id));
    }

    public function count(): int
    {
        return count($this->steps);
    }

    /**
     * Étapes de la première question à celle-ci comprise.
     *
     * @return list<Step>
     */
    public function path(int $id): array
    {
        $path = [];
        for ($step = $this->get($id); $step !== null; $step = $this->get($step['parent'])) {
            array_unshift($path, $step);
        }

        return $path;
    }

    /**
     * Ajoute la première question (parent 0) ou une réponse à une question ; null si c'est impossible.
     *
     * @param array<string, mixed> $input
     */
    public function add(int $parent, array $input): ?int
    {
        $allowed = $parent === 0 ? $this->steps === [] : ($this->get($parent)['kind'] ?? '') === self::QUESTION;
        if (!$allowed || $this->count() >= self::MAX_STEPS) {
            return null;
        }
        $id = $this->steps === [] ? 1 : max(array_keys($this->steps)) + 1;
        $content = self::content($input);
        if ($parent === 0) {
            $content = array_merge($content, ['answer' => '', 'kind' => self::QUESTION, 'items_id' => 0]);
        }
        $this->steps[$id] = ['id' => $id, 'parent' => $parent] + $content;

        return $id;
    }

    /**
     * Modifie une étape. Une question qui a des réponses reste une question : refusé (false) sinon.
     *
     * @param array<string, mixed> $input
     */
    public function update(int $id, array $input): bool
    {
        $step = $this->get($id);
        if ($step === null) {
            return false;
        }
        $content = self::content($input);
        if ($step['parent'] === 0) {
            $content = array_merge($content, ['answer' => '', 'kind' => self::QUESTION, 'items_id' => 0]);
        }
        if ($content['kind'] !== self::QUESTION && $this->children($id) !== []) {
            return false;
        }
        $this->steps[$id] = ['id' => $id, 'parent' => $step['parent']] + $content;

        return true;
    }

    /** Supprime une réponse et tout ce qui la suit ; la première question ne se supprime pas. */
    public function delete(int $id): bool
    {
        if (($this->get($id)['parent'] ?? 0) === 0) {
            return false;
        }
        foreach ($this->children($id) as $child) {
            $this->delete($child['id']);
        }
        unset($this->steps[$id]);

        return true;
    }

    /** Étapes supprimées avec celle-ci, elle comprise. */
    public function size(int $id): int
    {
        return array_reduce(
            $this->children($id),
            fn (int $total, array $child): int => $total + $this->size($child['id']),
            1
        );
    }

    /** Échange une réponse avec celle affichée juste avant ; false si elle est déjà la première. */
    public function moveUp(int $id): bool
    {
        $step = $this->get($id);
        $siblings = $step === null ? [] : array_column($this->children($step['parent']), 'id');
        $rank = array_search($id, $siblings, true);
        if ($rank === false || $rank === 0) {
            return false;
        }
        $previous = $siblings[$rank - 1];
        $steps = [];
        foreach ($this->steps as $key => $value) {
            $swapped = match ($key) {
                $id       => $previous,
                $previous => $id,
                default   => $key,
            };
            $steps[$swapped] = $this->steps[$swapped];
        }
        $this->steps = $steps;

        return true;
    }

    /**
     * Ce qui manque pour publier : identifiant de l'étape => problème.
     *
     * @return array<int, string>
     */
    public function problems(): array
    {
        $problems = [];
        foreach ($this->steps as $id => $step) {
            if (in_array($step['kind'], [self::QUESTION, self::MESSAGE], true) && $step['text'] === '') {
                $problems[$id] = self::NO_TEXT;
            } elseif ($step['kind'] === self::QUESTION && $this->children($id) === []) {
                $problems[$id] = self::NO_ANSWER;
            } elseif (in_array($step['kind'], [self::ARTICLE, self::FORM], true) && $step['items_id'] === 0) {
                $problems[$id] = self::NO_TARGET;
            } elseif ($step['parent'] !== 0 && $step['answer'] === '') {
                $problems[$id] = self::NO_TEXT;
            }
        }

        return $problems;
    }

    /** Prêt à être suivi : une première question et rien qui manque. */
    public function isComplete(): bool
    {
        return $this->root() !== null && $this->problems() === [];
    }
}
