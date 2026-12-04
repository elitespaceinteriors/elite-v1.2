<?php

namespace App\Livewire;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Livewire\Component;

class PrototypeScreen extends Component
{
    public string $screen = 'dashboard';
    public string $search = '';
    public string $category = '';
    public string $unit = '';
    public string $approval = '';
    public string $keywordMode = 'all';
    public int $pageSize = 10;
    public string $notice = '';
    public string $demoStatus = 'Preview only';
    public bool $showCatalog = false;
    public bool $customColumn = false;
    public array $lines = [];

    private const ITEMS = [
        ['id' => 'MB-1042', 'title' => 'Gypsum board partition, single layer', 'description' => 'Supply and install 12 mm gypsum board partition on GI framework.', 'category' => 'Partitions & Ceilings', 'unit' => 'SFT', 'rate' => '145.00', 'approval' => 'Approved', 'basis' => 'Reviewed', 'source' => 'Reviewed rate'],
        ['id' => 'MB-1188', 'title' => 'Vitrified tile flooring, standard', 'description' => 'Supply and lay vitrified flooring with approved adhesive and grout.', 'category' => 'Flooring & Stone', 'unit' => 'SFT', 'rate' => '182.50', 'approval' => 'Review', 'basis' => 'Historical', 'source' => 'Past project'],
        ['id' => 'MB-2206', 'title' => 'Modular switch point, 6A', 'description' => 'Provide wiring, concealed box, modular switch and plate.', 'category' => 'Electrical', 'unit' => 'Point', 'rate' => '780.00', 'approval' => 'Approved', 'basis' => 'Reviewed', 'source' => 'Supplier quote'],
        ['id' => 'MB-3021', 'title' => 'Interior emulsion paint, two coats', 'description' => 'Prepare surface, primer and two coats of premium interior emulsion.', 'category' => 'Painting', 'unit' => 'SFT', 'rate' => '32.00', 'approval' => 'Approved', 'basis' => 'Reviewed', 'source' => 'Reviewed rate'],
        ['id' => 'MB-4108', 'title' => 'Custom reception desk, laminate finish', 'description' => 'Factory made joinery with storage, cable management and hardware.', 'category' => 'Furniture & Joinery', 'unit' => 'No.', 'rate' => '48500.00', 'approval' => 'Review', 'basis' => 'Historical', 'source' => 'Past project'],
        ['id' => 'MB-5076', 'title' => 'Copper pipe, 15 mm diameter', 'description' => 'Supply and install copper pipe with fittings and pressure test.', 'category' => 'Plumbing & Sanitary', 'unit' => 'RMT', 'rate' => '420.00', 'approval' => 'Approved', 'basis' => 'Reviewed', 'source' => 'Supplier quote'],
    ];

    public function mount(string $screen = 'dashboard'): void
    {
        $this->screen = $screen;
        if ($screen === 'prepare-quote') {
            $this->lines = [
                ['id' => 'MB-1042', 'title' => 'Gypsum board partition, single layer', 'unit' => 'SFT', 'qty' => '120', 'rate' => '145.00'],
                ['id' => 'MB-3021', 'title' => 'Interior emulsion paint, two coats', 'unit' => 'SFT', 'qty' => '240', 'rate' => '32.00'],
            ];
        }
    }

    public function getMetaProperty(): array
    {
        return [
            'dashboard' => ['Dashboard', 'Resume work and review the preview workspace.'],
            'items' => ['MBOQ items', 'Search and review the synthetic catalog preview.'],
            'item-details' => ['Item details', 'Review a representative item and its rate context.'],
            'rate-review' => ['Rate review', 'Compare proposed and current rate states.'],
            'prepare-quote' => ['Prepare quotation', 'A productivity workspace preview. No commercial records are saved.'],
            'drafts' => ['Working drafts', 'Resume synthetic quotation drafts.'],
            'saved-quotations' => ['Saved quotations', 'A preview of the searchable quotation register.'],
            'purchase-orders' => ['Purchase orders', 'Review purchase-order record layout and relationships.'],
            'clients' => ['Clients', 'Review client management layout using synthetic records.'],
            'sources' => ['Source management', 'Review source import and rate-reference controls.'],
            'settings' => ['System settings', 'Authentication configuration readiness and safe labels.'],
            'showcase' => ['UI component showcase', 'Reusable component states for development review.'],
        ][$this->screen] ?? ['Workspace preview', 'Synthetic Phase 1 interface.'];
    }

    public function getCatalogProperty(): array
    {
        $terms = preg_split('/\s+/', mb_strtolower(trim($this->search)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(self::ITEMS, function (array $item) use ($terms): bool {
            $searchable = mb_strtolower(implode(' ', [$item['id'], $item['title'], $item['description'], $item['category'], $item['unit']]));
            $matches = array_filter($terms, fn (string $term): bool => str_contains($searchable, $term));
            $matchesTerms = $terms === [] || ($this->keywordMode === 'any' ? count($matches) > 0 : count($matches) === count($terms));

            return $matchesTerms
                && ($this->category === '' || $this->category === $item['category'])
                && ($this->unit === '' || $this->unit === $item['unit'])
                && ($this->approval === '' || $this->approval === $item['approval']);
        }));
    }

    public function addCatalogItem(string $id): void
    {
        $item = collect(self::ITEMS)->firstWhere('id', $id);
        if (! $item) return;
        $this->lines[] = ['id' => $item['id'], 'title' => $item['title'], 'unit' => $item['unit'], 'qty' => '1', 'rate' => $item['rate']];
        $this->notice = 'Added to preview. No quotation record was written.';
    }

    public function addCustomLine(): void
    {
        $this->lines[] = ['id' => 'CUSTOM', 'title' => 'Custom line item', 'unit' => 'Lumsum', 'qty' => '1', 'rate' => '0.00'];
    }

    public function duplicateLine(int $index): void
    {
        if (isset($this->lines[$index])) array_splice($this->lines, $index + 1, 0, [$this->lines[$index]]);
    }

    public function removeLine(int $index): void
    {
        if (! isset($this->lines[$index])) return;
        array_splice($this->lines, $index, 1);
        $this->notice = 'Preview row removed. This action did not affect a saved quotation.';
    }

    public function moveLine(int $index, int $direction): void
    {
        $destination = $index + $direction;
        if (! isset($this->lines[$index], $this->lines[$destination])) return;
        [$this->lines[$index], $this->lines[$destination]] = [$this->lines[$destination], $this->lines[$index]];
    }

    public function savePreview(): void
    {
        $this->demoStatus = 'Preview only — nothing saved';
        $this->notice = 'This screen demonstrates the save experience. Commercial persistence begins after Phase 1 approval.';
    }

    public function amount(array $line): string
    {
        return (string) BigDecimal::of((string) ($line['qty'] ?? '0'))
            ->multipliedBy((string) ($line['rate'] ?? '0'))
            ->toScale(2, RoundingMode::HalfUp);
    }

    public function subtotal(): string
    {
        $subtotal = BigDecimal::zero();
        foreach ($this->lines as $line) $subtotal = $subtotal->plus($this->amount($line));
        return (string) $subtotal->toScale(2, RoundingMode::HalfUp);
    }

    public function taxPreview(): string
    {
        return (string) BigDecimal::of($this->subtotal())->multipliedBy('0.18')->toScale(2, RoundingMode::HalfUp);
    }

    public function grandTotalPreview(): string
    {
        return (string) BigDecimal::of($this->subtotal())->plus($this->taxPreview())->toScale(2, RoundingMode::HalfUp);
    }

    public function render(): mixed
    {
        $meta = $this->getMetaProperty();
        return view('livewire.prototype-screen', ['meta' => $meta, 'catalog' => $this->getCatalogProperty()])
            ->layout('components.layouts.app', ['title' => $meta[0]]);
    }
}
