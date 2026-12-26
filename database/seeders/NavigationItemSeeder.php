<?php

namespace Database\Seeders;

use App\Models\NavigationItem;
use Illuminate\Database\Seeder;

class NavigationItemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $items = [
            [
                'slug' => 'rates',
                'type' => 'link',
                'label' => 'nav.rates',
                'icon' => 'rates',
                'url' => '/rates',
                'sort_order' => 1,
                'is_enabled' => true,
                'groups' => null,
            ],
            [
                'slug' => 'banks',
                'type' => 'dropdown',
                'label' => 'nav.banks',
                'icon' => 'banking',
                'url' => '/banks',
                'sort_order' => 2,
                'is_enabled' => true,
                'groups' => [
                    [
                        [
                            'slug' => 'loans',
                            'label' => 'nav.banking_groups.loans',
                            'items' => [
                                [
                                    'slug' => 'mortgages',
                                    'label' => 'banks.category.mortgages.title',
                                    'url' => '/banks/mortgages',
                                ],
                                [
                                    'slug' => 'personal-loans',
                                    'label' => 'banks.category.personal-loans.title',
                                    'url' => '/banks/personal-loans',
                                ],
                                [
                                    'slug' => 'business-loans',
                                    'label' => 'banks.category.business-loans.title',
                                    'url' => '/banks/business-loans',
                                ],
                                [
                                    'slug' => 'student-loans',
                                    'label' => 'banks.category.student-loans.title',
                                    'url' => '/banks/student-loans',
                                ],
                            ],
                        ],
                    ],
                    [
                        [
                            'slug' => 'cards',
                            'label' => 'nav.banking_groups.cards',
                            'items' => [
                                [
                                    'slug' => 'credit-cards',
                                    'label' => 'banks.category.credit-cards.title',
                                    'url' => '/banks/credit-cards',
                                ],
                            ],
                        ],
                        [
                            'slug' => 'saving',
                            'label' => 'nav.banking_groups.saving',
                            'items' => [
                                [
                                    'slug' => 'banking',
                                    'label' => 'banks.category.banking.title',
                                    'url' => '/banks/banking',
                                ],
                                [
                                    'slug' => 'investing',
                                    'label' => 'banks.category.investing.title',
                                    'url' => '/banks/investing',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'insurance',
                'type' => 'link',
                'label' => 'nav.insurance',
                'icon' => 'insurance',
                'url' => '/insurance/auto',
                'sort_order' => 3,
                'is_enabled' => true,
                'groups' => null,
            ],
            [
                'slug' => 'travel',
                'type' => 'link',
                'label' => 'nav.travel',
                'icon' => 'travel',
                'url' => '/tourism',
                'sort_order' => 4,
                'is_enabled' => true,
                'groups' => null,
            ],
            [
                'slug' => 'about',
                'type' => 'link',
                'label' => 'nav.about',
                'icon' => 'about',
                'url' => '/about',
                'sort_order' => 5,
                'is_enabled' => true,
                'groups' => null,
            ],
        ];

        foreach ($items as $item) {
            NavigationItem::updateOrCreate(
                ['slug' => $item['slug']],
                $item,
            );
        }
    }
}
