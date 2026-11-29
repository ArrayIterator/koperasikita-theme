<?php

declare(strict_types=1);

namespace KoperasiKita\Widgets;

use WP_Widget;

/**
 * Title widget: a standalone title for any widget area, styled by
 * the shared widget header styles - the same five styles every
 * other widget's header uses.
 */
final class TitleWidget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct(
            'kk_title',
            __('KK Title', 'koperasikita'),
            [
                'description' => __('A standalone title for any widget area.', 'koperasikita'),
                'classname' => 'kk-title-widget',
                'customize_selective_refresh' => true,
            ]
        );
    }

    /** @param array<string, mixed> $args Display arguments. @param array<string, mixed> $instance Widget settings. */
    public function widget($args, $instance): void
    {
        $title = isset($instance['title']) ? (string) $instance['title'] : '';
        $style = WidgetHeader::style($instance);

        // A widget with no title has no style: render nothing at
        // all, not even the container. A hidden header is a hidden
        // widget - this widget is only a title.
        if (trim($title) === '' || $style === WidgetHeader::HIDE) {
            return;
        }

        echo WidgetSpacing::apply(WidgetHeader::beforeWidget($args, $style, $title), WidgetSpacing::margins($instance)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        WidgetHeader::render($args, $title, $style);

        echo $args['after_widget'] ?? '';
    }

    /** @param array<string, mixed> $instance Widget settings. */
    public function form($instance): void
    {
        $title = isset($instance['title']) ? (string) $instance['title'] : '';
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>">
                <?php esc_html_e('Title', 'koperasikita'); ?>
            </label>
            <input
                class="widefat"
                type="text"
                id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                name="<?php echo esc_attr($this->get_field_name('title')); ?>"
                value="<?php echo esc_attr($title); ?>"
            >
        </p>
        <?php WidgetHeader::field($this, $instance); ?>
        <?php WidgetSpacing::field($this, $instance); ?>
        <?php
    }

    /**
     * @param array<string, mixed> $new New settings.
     * @param array<string, mixed> $old Previous settings.
     * @return array<string, mixed>
     */
    public function update($new, $old): array
    {
        $instance = [];
        $instance['title'] = isset($new['title']) ? sanitize_text_field((string) $new['title']) : '';
        $instance['header_style'] = WidgetHeader::sanitize($new['header_style'] ?? WidgetHeader::NO_BORDER);
        $instance = array_merge($instance, WidgetSpacing::sanitizeInstance($new, $old));

        return $instance;
    }
}
