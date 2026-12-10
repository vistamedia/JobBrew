<?php

namespace App\Ingestion\Filters;

use App\Ingestion\Geo\Communes;
use App\Models\Offer;

/**
 * Runs the exclusion filters of the master profile, in the order of the
 * specification; the first one triggered gives the "no" verdict.
 */
final class ExclusionFilters
{
    /** @var list<ExclusionFilter> */
    private readonly array $filters;

    public function __construct(private readonly Communes $communes)
    {
        $this->filters = [
            new InfrastructureFilter,
            new NonPhpStackFilter,
            new UnmasteredFrameworkFilter,
            new ContractFilter,
            new LocationFilter($communes),
            new SalaryFilter,
        ];
    }

    public function parameters(): FilterParameters
    {
        return FilterParameters::fromProfile($this->communes);
    }

    public function evaluate(Offer $offer, ?FilterParameters $parameters = null): ?FilterHit
    {
        $parameters ??= $this->parameters();

        foreach ($this->filters as $filter) {
            if (! $parameters->has($filter->key())) {
                continue;
            }

            $detail = $filter->check($offer, $parameters);

            if ($detail !== null) {
                return new FilterHit($filter->key(), $parameters->rule($filter->key()), $detail);
            }
        }

        return null;
    }
}
