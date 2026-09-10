<?php

$finder = PhpCsFixer\Finder::create()
    ->in([
        __DIR__ . '/includes',
        __DIR__ . '/pages',
        __DIR__ . '/api',
        __DIR__ . '/cron',
    ])
    ->name('*.php')
    ->notName('*.blade.php')
    ->ignoreDotFiles(true)
    ->ignoreVCS(true);

$config = new PhpCsFixer\Config();
return $config->setRules([
    '@PSR12' => true,
    'strict_param' => true,
    'array_syntax' => ['syntax' => 'short'],
    'blank_line_before_statement' => [
        'statements' => ['break', 'continue', 'declare', 'return', 'throw', 'try', 'if'],
    ],
    'no_unused_imports' => true,
    'not_operator_with_successor_space' => true,
    'trailing_comma_in_multiline' => [
        'elements' => ['arrays'],
    ],
    'single_quote' => [
        'strings_containing_single_quote_chars' => false,
    ],
    'yoda_style' => [
        'equal' => false,
        'identical' => false,
        'less_and_greater' => false,
    ],
    'php_unit_method_casing' => [
        'case' => 'camel_case',
    ],
    'php_unit_test_case_static_method_calls' => [
        'call_type' => 'self',
    ],
    'no_superfluous_phpdoc_tags' => true,
    'phpdoc_align' => [
        'align' => 'left',
    ],
    'phpdoc_summary' => false,
    'phpdoc_to_return_type' => true,
    'return_type_declaration' => [
        'space_before' => 'one',
    ],
    'native_function_invocation' => [
        'include' => ['@all'],
    ],
    'ordered_imports' => [
        'sort_algorithm' => 'alpha',
    ],
    'no_extra_blank_lines' => [
        'tokens' => [
            'extra',
            'throw',
            'use',
            'curly_brace_block',
            'parenthesis_brace_block',
            'square_brace_block',
        ],
    ],
])->setFinder($finder)->setRiskyAllowed(true);