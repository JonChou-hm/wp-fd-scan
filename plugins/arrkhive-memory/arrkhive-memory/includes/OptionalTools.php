<?php
namespace ArrkhiveMemory;
defined('ABSPATH') || exit;

/** Contextual information only: no premium implementation, gate, tracking or global notice. */
final class OptionalTools
{
    public static function render(string $context): void
    {
        $feature=$context==='cloud'?'cloud':'handover';
        if ((bool)apply_filters('arrkhive_memory_has_premium_tool',false,$feature)) return;
        $title=$feature==='cloud'?__('Optional cloud connections','arrkhive-memory'):__('Optional role instructions and handover packs','arrkhive-memory');
        $benefit=$feature==='cloud'?__('Paid cloud connections can keep additional copies in your association’s Google Drive or Dropbox account. Notes, links, configured private local uploads and local export remain free.','arrkhive-memory'):__('Paid Handover tools bring role instructions, procedures and linked records together in a pack for the next person. The continuity fields here are free and stay with your records.','arrkhive-memory');
        echo '<details class="arrkhive-memory-optional"><summary>'.esc_html($title).'</summary><p>'.esc_html($benefit).'</p><p><a href="'.esc_url(admin_url('admin.php?page=arrkhive-memory-paid-tools')).'">'.esc_html__('See paid tools and upgrade compatibility','arrkhive-memory').'</a></p></details>';
    }

    public static function page(): void
    {
        if (!Access::canView()) wp_die(esc_html__('You cannot view this page.','arrkhive-memory'),'',403);
        echo '<div class="wrap arrkhive-memory"><h1>'.esc_html__('Optional paid tools','arrkhive-memory').'</h1><p>'.esc_html__('Keep using all free Memory features without upgrading. No fields above are payment-locked.','arrkhive-memory').'</p><h2>'.esc_html__('Cloud connections','arrkhive-memory').'</h2><p>'.esc_html__('Connect Google Drive or Dropbox for additional cloud copies. Local file privacy still depends on correctly configured private hosting.','arrkhive-memory').'</p><h2>'.esc_html__('Handover','arrkhive-memory').'</h2><p>'.esc_html__('Bring role instructions, procedures and related records into a handover pack for the next committee.','arrkhive-memory').'</p><h2>'.esc_html__('Upgrade compatibility','arrkhive-memory').'</h2><p>'.esc_html__('The currently available paid Arrkhive is a separate plugin. The new add-on upgrade path for Arrkhive Memory is still being tested and is not released. Check compatibility before purchasing for use with Arrkhive Memory. No add-on price or release date is promised here.','arrkhive-memory').'</p><p><a href="https://arrkhive.com/#plans" target="_blank" rel="noopener noreferrer">'.esc_html__('Compare the currently available paid Arrkhive (opens in a new tab)','arrkhive-memory').'</a></p><p><a href="'.esc_url(admin_url('admin.php?page=arrkhive-memory')).'">'.esc_html__('Return to free Memory','arrkhive-memory').'</a></p></div>';
    }
}
