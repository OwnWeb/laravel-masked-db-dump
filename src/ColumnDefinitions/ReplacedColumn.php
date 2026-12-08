<?php

namespace BeyondCode\LaravelMaskedDumper\ColumnDefinitions;

use BeyondCode\LaravelMaskedDumper\Contracts\Column;
use Faker\Factory;

class ReplacedColumn implements Column
{
    protected $column;
    protected $replacer;

    /** @var \Faker\Generator|null */
    protected $faker;

    public function __construct(string $column, $replacer)
    {
        $this->column = $column;
        $this->replacer = $replacer;
    }

    public function modifyValue($value)
    {
        if (is_callable($this->replacer)) {
            $this->faker ??= Factory::create();

            return call_user_func_array($this->replacer, [$this->faker, $value]);
        }

        return $this->replacer;
    }
}
