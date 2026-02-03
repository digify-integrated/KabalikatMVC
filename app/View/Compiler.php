<?php
declare(strict_types=1);

namespace App\View;

/**
 * -------------------------------------------------------------------------
 * Compiler
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * Your templates (views) can contain friendly directives like:
 *
 *   @extends('layouts.app')
 *   @section('content') ... @endsection
 *   @yield('content')
 *   @include('partials.note')
 *   {{ $name }}     (escaped output)
 *   {!! $html !!}   (raw output - NOT escaped)
 *   @csrf           (adds a CSRF hidden field)
 *
 * This Compiler converts those directives into plain PHP code,
 * so PHP can execute them quickly.
 *
 * Security note:
 * - {{ ... }} is safe because it uses e(...) which escapes HTML.
 * - {!! ... !!} is NOT safe. Use it only for trusted HTML.
 */
final class Compiler
{
    /**
     * Compile template contents to executable PHP.
     */
    public function compile(string $value): string
    {
        // Remove Blade-style comments: {{-- ... --}}
        // Note: this is purely a convenience feature (not security-related).
        $value = preg_replace('/\{\-\-.*?\-\-\}/s', '', $value) ?? $value;

        /**
         * Compile @extends first (it is usually near the top).
         * Example:
         *   @extends('layouts.app')
         */
        $value = preg_replace_callback(
            '/@extends\s*\(\s*[\'"](.+?)[\'"]\s*\)\s*/m',
            static fn(array $m): string => '<?php $__viewFactory->extend(' . var_export($m[1], true) . '); ?>',
            $value
        ) ?? $value;

        /**
         * Compile @section blocks as a single unit:
         *   @section('content') ... @endsection
         *
         * This becomes:
         *   $__viewFactory->startSection('content');
         *   ...body...
         *   $__viewFactory->endSection();
         *
         * We do it as one block so we never generate mismatched start/end calls.
         */
        $value = preg_replace_callback(
            '/@section\s*\(\s*[\'"](.+?)[\'"]\s*\)(.*?)@endsection/s',
            static function (array $m): string {
                $name = $m[1];
                $body = $m[2];

                return '<?php $__viewFactory->startSection(' . var_export($name, true) . '); ?>'
                    . $body
                    . '<?php $__viewFactory->endSection(); ?>';
            },
            $value
        ) ?? $value;

        /**
         * Compile @yield('content')
         */
        $value = preg_replace_callback(
            '/@yield\s*\(\s*[\'"](.+?)[\'"]\s*\)\s*/m',
            static fn(array $m): string => '<?= $__viewFactory->yieldSection(' . var_export($m[1], true) . ') ?>',
            $value
        ) ?? $value;

        /**
         * Compile @include('partials.note', ['x' => 1])
         */
        $value = preg_replace_callback(
            '/@include\s*\(\s*[\'"](.+?)[\'"]\s*(?:,\s*(.+?))?\s*\)\s*/m',
            static function (array $m): string {
                $view = $m[1];
                $data = $m[2] ?? '[]';
                return '<?= view(' . var_export($view, true) . ', ' . $data . ') ?>';
            },
            $value
        ) ?? $value;

        /**
         * Raw echo: {!! ... !!}
         * This is NOT escaped. Use only with trusted HTML.
         */
        $value = preg_replace_callback(
            '/\{\!\!\s*(.+?)\s*\!\!\}/s',
            static fn(array $m): string => '<?= ' . $m[1] . ' ?>',
            $value
        ) ?? $value;

        /**
         * Escaped echo: {{ ... }}
         * Safe by default because it runs through e(...)
         */
        $value = preg_replace_callback(
            '/\{\{\s*(.+?)\s*\}\}/s',
            static fn(array $m): string => '<?= e(' . $m[1] . ') ?>',
            $value
        ) ?? $value;

        /**
         * CSRF shortcut:
         *   @csrf  =>  <?= csrf_field() ?>
         */
        $value = preg_replace('/@csrf\b/m', '<?= csrf_field() ?>', $value) ?? $value;

        /**
         * @parent support:
         * In section bodies you may write @parent to include the parent layout section content.
         *
         * Example:
         *   @section('content')
         *     @parent
         *     <p>More content</p>
         *   @endsection
         */
        $value = preg_replace('/@parent\b/m', '<?= $__viewFactory->parentSection() ?>', $value) ?? $value;

        return $value;
    }
}
