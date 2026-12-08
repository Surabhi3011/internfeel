<?php
/**
 * Ambassador guidelines (/ambassadors/guidelines/).
 *
 * @package InternFeel
 */

defined( 'ABSPATH' ) || exit;

use InternFeel\Ambassadors\Pages;

get_header();
?>
<article class="if-container if-legal">
	<p class="small"><a href="<?php echo esc_url( Pages::url() ); ?>">← <?php esc_html_e( 'Campus Ambassador Program', 'internfeel' ); ?></a></p>
	<h1 class="heading-1"><?php esc_html_e( 'Ambassador guidelines', 'internfeel' ); ?></h1>
	<p class="body-lg"><?php esc_html_e( 'You represent the students who trust InternFeel with their stories. These are the rules that keep that trust.', 'internfeel' ); ?></p>
	<?php get_template_part( 'template-parts/amb-guidelines' ); ?>
</article>
<?php
get_footer();
