<?php

// existing-checked: tests/return-capabilities-check.php - that one boots WordPress for capabilities; this one is a pure item check and runs on any machine.

/**
 * The per-type item rule in ReturnRequestForm::collectItems(). Run with:
 * php tests/item-returnable-filter-check.php
 *
 * What matters: the filter sees the chosen type, an excluded line is dropped
 * from what the server collects, and a mixed selection records the excluded
 * name so the form can say which line was left out.
 */

declare(strict_types=1);

namespace {
    define('ABSPATH', __DIR__);

    ini_set('zend.assertions', '1');
    ini_set('assert.exception', '1');

    function map_deep(mixed $value, callable $callback): mixed
    {
        if (is_array($value)) {
            return array_map(static fn ($item) => map_deep($item, $callback), $value);
        }

        return $callback($value);
    }

    function wp_unslash(mixed $value): mixed
    {
        return $value;
    }

    function absint(mixed $value): int
    {
        return abs((int) $value);
    }

    /** @var callable|null */
    $GLOBALS['filter'] = null;

    function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
    {
        if ('returns/item_returnable' === $hook && null !== $GLOBALS['filter']) {
            return ($GLOBALS['filter'])($value, ...$args);
        }

        return $value;
    }

    class WC_Order
    {
        /** @param array<int, WC_Order_Item_Product> $items */
        public function __construct(private array $items)
        {
        }

        /** @return array<int, WC_Order_Item_Product> */
        public function get_items(): array
        {
            return $this->items;
        }
    }

    class WC_Order_Item_Product
    {
        public function __construct(private string $name, private int $qty = 1)
        {
        }

        public function get_name(): string
        {
            return $this->name;
        }

        public function get_quantity(): int
        {
            return $this->qty;
        }
    }
}

namespace Returns\Contract {
    interface HasHooks
    {
        public function registerHooks(): void;
    }
}

namespace Returns\PostType {
    final class ReturnRequest
    {
    }
}

namespace Returns\Service {
    final class GuestAccess
    {
    }
}

namespace {
    require __DIR__ . '/../src/Service/ReturnRequestForm.php';

    use Returns\Service\ReturnRequestForm;
    use Returns\PostType\ReturnRequest;
    use Returns\Service\GuestAccess;

    $form = (new \ReflectionClass(ReturnRequestForm::class))->newInstanceWithoutConstructor();
    $collect = new \ReflectionMethod(ReturnRequestForm::class, 'collectItems');
    $collect->setAccessible(true);
    $excludedNames = new \ReflectionProperty(ReturnRequestForm::class, 'excludedNames');
    $excludedNames->setAccessible(true);

    $order = new WC_Order([7 => new WC_Order_Item_Product('Mug', 3), 9 => new WC_Order_Item_Product('Earplugs')]);

    // The shop excludes item 9 for returns only.
    $GLOBALS['filter'] = static fn (bool $allowed, WC_Order_Item_Product $item, WC_Order $order, string $type): bool
        => 'return' !== $type || 'Earplugs' !== $item->get_name();

    $select = static function (array $ids): void {
        $_POST['returns_items'] = $ids;
        $_POST['returns_qty'] = array_fill_keys($ids, 1);
    };
    $_POST = [];

    // 1. A plain return of both lines keeps only the allowed one, and names the
    //    excluded one so the form can report it.
    $select([7, 9]);
    assert([['item_id' => 7, 'name' => 'Mug', 'qty' => 1]] === $collect->invoke($form, $order, 'return'), 'an excluded return line is not collected');
    assert(['Earplugs'] === $excludedNames->getValue($form), 'the excluded line is named');

    // 2. The same two lines in a complaint are both collected.
    $fresh = (new \ReflectionClass(ReturnRequestForm::class))->newInstanceWithoutConstructor();
    $select([7, 9]);
    assert(2 === count($collect->invoke($fresh, $order, 'complaint')), 'a complaint keeps an excluded product');
    assert([] === $excludedNames->getValue($fresh), 'nothing is named for a complaint');

    // 3. An unselected excluded line is not named at all.
    $fresh = (new \ReflectionClass(ReturnRequestForm::class))->newInstanceWithoutConstructor();
    $select([7]);
    assert(1 === count($collect->invoke($fresh, $order, 'return')), 'the selected line is collected');
    assert([] === $excludedNames->getValue($fresh), 'an unselected line is not named');

    $_POST = [];

    echo "item returnable: OK\n";
}
