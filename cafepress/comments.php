<?php
/**
 * Comments template.
 *
 * @package CafePress\Theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( post_password_required() ) {
	return;
}
?>
<section id="comments" class="cp-comments">
	<?php if ( have_comments() ) : ?>
		<h2 class="cp-comments__title">
			<?php
			printf(
				/* translators: %s: comment count. */
				esc_html( _n( '%s comment', '%s comments', get_comments_number(), 'cafepress' ) ),
				esc_html( (string) number_format_i18n( get_comments_number() ) )
			);
			?>
		</h2>

		<ol class="cp-comments__list">
			<?php
			wp_list_comments( array(
				'style'      => 'ol',
				'short_ping' => true,
				'avatar_size' => 44,
			) );
			?>
		</ol>

		<?php
		the_comments_pagination( array(
			'prev_text' => esc_html__( 'Previous', 'cafepress' ),
			'next_text' => esc_html__( 'Next', 'cafepress' ),
		) );
		?>
	<?php endif; ?>

	<?php
	comment_form( array(
		'class_submit' => 'cp-button',
		'title_reply'  => esc_html__( 'Leave a comment', 'cafepress' ),
	) );
	?>
</section>
