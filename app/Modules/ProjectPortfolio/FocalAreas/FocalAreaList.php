<?php

namespace App\Modules\ProjectPortfolio\FocalAreas;

use App\Modules\ProjectPortfolio\Enums\FocalArea;

/**
 * The focal areas a project has, checked: at least one, each one of GEF's
 * (FocalArea), each once, in the order the portal lists them. Whatever a
 * form or a stored snapshot gives goes through from() before it is saved.
 */
final readonly class FocalAreaList
{
    /** @param  list<FocalArea>  $areas */
    private function __construct(private array $areas) {}

    /**
     * @throws InvalidFocalAreas when the value isn't a list of GEF's focal areas, or is empty
     */
    public static function from(mixed $values): self
    {
        if (! is_array($values) || ! array_is_list($values)) {
            throw new InvalidFocalAreas('Choose the focal areas from the list.');
        }

        $chosen = [];

        foreach ($values as $value) {
            $area = is_string($value) ? FocalArea::tryFrom($value) : null;

            if ($area === null) {
                throw new InvalidFocalAreas('Choose the focal areas from the list: '.implode(', ', FocalArea::options()).'.');
            }

            $chosen[$area->value] = true;
        }

        $areas = array_values(array_filter(FocalArea::cases(), static fn (FocalArea $area): bool => isset($chosen[$area->value])));

        if ($areas === []) {
            throw new InvalidFocalAreas('Choose at least one focal area: GEF’s page for the project lists them.');
        }

        return new self($areas);
    }

    /**
     * The names, as the project stores them.
     *
     * @return list<string>
     */
    public function values(): array
    {
        return array_map(static fn (FocalArea $area): string => $area->value, $this->areas);
    }

    /** Whether a project's stored focal areas are these, in any order. */
    public function isSameAs(mixed $stored): bool
    {
        return self::same($this->values(), $stored);
    }

    /** Whether two stored lists of focal areas name the same ones, in any order. */
    public static function same(mixed $one, mixed $other): bool
    {
        return self::sorted($one) === self::sorted($other);
    }

    /** Such as "Biodiversity, Land Degradation". */
    public function text(): string
    {
        return self::describe($this->values());
    }

    /**
     * Stored focal areas as text, for screens and the audit log; "None" for none.
     */
    public static function describe(mixed $stored): string
    {
        $names = is_array($stored) ? array_filter($stored, is_string(...)) : [];

        return $names === [] ? 'None' : implode(', ', $names);
    }

    /** @return list<string> */
    private static function sorted(mixed $stored): array
    {
        $names = is_array($stored) ? array_values(array_unique(array_filter($stored, is_string(...)))) : [];
        sort($names);

        return $names;
    }
}
