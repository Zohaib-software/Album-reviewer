<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class RatingExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('rating_format', [$this, 'formatRating']),
        ];
    }

    public function formatRating(?float $rating): string
    {
        if ($rating === null) {
            return 'N/A';
        }

        $rounded = round($rating); // Round to nearest integer
        return (int)$rounded . '/5';
    }
}

