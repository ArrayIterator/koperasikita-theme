<?php

declare(strict_types=1);

namespace KoperasiKita\Customizer;

use KoperasiKita\Icons\Icon;
use WP_Customize_Control;

/**
 * A visual icon picker for a Customizer setting, reusing the shared
 * menu icon popup (Setup\MenuIcons) instead of a name-only select.
 *
 * The control renders a "Choose icon" button, a live SVG preview of
 * the current icon and its name. The button opens the same searchable
 * grid popup the nav menu and the Agenda widget use; picking an icon
 * writes it into the linked hidden input, which the Customizer picks
 * up as the setting value (the picker dispatches a change event, the
 * same sync TermSelectControl uses). "Remove icon" in the popup resets
 * to the setting's default, declared on the input as
 * data-kk-menu-icon-default.
 *
 * No colour picker: the setting has no colour, and the popup's colour
 * row is a menu-item concern only.
 */
final class MenuIconControl extends WP_Customize_Control
{
    public function render_content(): void
    {
        $current = (string) $this->value();

        if ('' === $current || !Icon::exists($current)) {
            $current = 'menu';
        }
        ?>
        <span class="customize-control-title"><?php echo esc_html($this->label); ?></span>
        <?php if ($this->description !== '') : ?>
            <span class="description customize-control-description"><?php echo esc_html($this->description); ?></span>
        <?php endif; ?>
        <span class="kk-menu-icon-field">
            <span class="kk-menu-icon-row">
                <button type="button" class="button" data-kk-widget-icon-pick="<?php echo esc_attr($this->id); ?>">
                    <?php esc_html_e('Choose icon', 'koperasikita'); ?>
                </button>
            </span>
            <span class="kk-menu-icon-row kk-menu-icon-row--preview">
                <span class="kk-menu-icon-preview" data-kk-menu-icon-preview="<?php echo esc_attr($this->id); ?>"><?php echo Icon::svg($current, 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
            </span>
            <span class="kk-menu-icon-name" data-kk-menu-icon-name="<?php echo esc_attr($this->id); ?>"><?php echo esc_html($current); ?></span>
            <input type="hidden" <?php $this->link(); ?> value="<?php echo esc_attr($current); ?>" data-kk-menu-icon-input="<?php echo esc_attr($this->id); ?>" data-kk-menu-icon-default="menu">
        </span>
        <?php
    }
}
