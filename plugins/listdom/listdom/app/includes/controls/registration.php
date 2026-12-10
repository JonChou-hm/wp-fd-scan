<?php

/** Select canonical controls for a native builder. */
interface LSD_Controls_Registration
{
    /** Identify a control already owned by the native builder. */
    public static function native_equivalent(string $widget, array $control): ?array;

    /**
     * Return the builder identifier used by saved mappings.
     *
     * @return string
     */
    public function builder(): string;

    /**
     * List supported controls without a native owner.
     *
     * @param string $widget
     * @return array
     */
    public function generated_ids(string $widget): array;

    /** List generated Content controls, optionally restricted to an ID prefix. */
    public function generated_content_ids(string $widget, string $prefix = ''): array;

    /** List generated Style controls that need canonical CSS. */
    public function generated_style_ids(string $widget): array;

    /**
     * List controls needed by the native registration path.
     *
     * @param string $widget
     * @param array $selected Legacy selection hints.
     * @return array
     */
    public function registration_ids(string $widget, array $selected = []): array;
}
