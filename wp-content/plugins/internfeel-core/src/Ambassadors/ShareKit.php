<?php
/**
 * The dashboard's share kit (spec "Ambassador guidelines and share templates"): the ready-made
 * messages with the ambassador's link filled in, and a QR code of the link.
 *
 * @package InternFeel
 */

declare(strict_types=1);

namespace InternFeel\Ambassadors;

use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

defined( 'ABSPATH' ) || exit;

/**
 * Messages are plain text. {name} and {company} in the one-to-one message are left for the
 * ambassador to fill in.
 */
final class ShareKit {

	/**
	 * The messages, keyed by channel.
	 *
	 * @param array<string, mixed> $ambassador Ambassador.
	 * @phpstan-param array{referral_code: string, college_id: int, season_id: int} $ambassador
	 * @return array<string, array{label: string, text: string, share: string}> label, text and a share link ('' when the channel has none).
	 */
	public static function messages( array $ambassador ): array {
		$link    = Roster::link( $ambassador['referral_code'] );
		$college = Colleges::label( $ambassador['college_id'] );
		$college = '' === $college ? __( 'my college', 'internfeel' ) : $college;
		$season  = Seasons::get( $ambassador['season_id'] );
		$name    = null === $season ? '' : $season['name'];
		$number  = (string) preg_replace( '/\D/', '', $name );

		$group = sprintf(
			/* translators: %s: the ambassador's link. */
			__( 'Hey everyone! If you’ve done an internship (even a short or unpaid one), please share your experience on InternFeel. It helps juniors know what the stipend, work and culture are actually like before they apply. You can post anonymously, and every post is verified. Takes about 10 minutes: %s', 'internfeel' ),
			$link
		);
		$personal = sprintf(
			/* translators: 1: college, 2: the ambassador's link. {name} and {company} are left for the ambassador to fill in. */
			__( 'Hi {name}! I’m an InternFeel Campus Ambassador for %1$s. You interned at {company} right? Would you share your experience on InternFeel? Juniors would really benefit, and you can post anonymously. You also get a contributor certificate once it’s approved: %2$s', 'internfeel' ),
			$college,
			$link
		);
		$linkedin = sprintf(
			/* translators: 1: college, 2: season number, 3: the ambassador's link. */
			__( 'I’ve joined InternFeel as a Campus Ambassador for %1$s for Season %2$s. Most of us pick internships without knowing what they’re really like. InternFeel collects verified internship experiences from students, with an option to stay anonymous. If you’ve interned anywhere, your experience could help someone choose better. Share yours here: %3$s #internships #students #careers', 'internfeel' ),
			$college,
			'' === $number ? $name : $number,
			$link
		);
		$story = __( 'Did an internship? Tell juniors what it was really like. Anonymous option, verified posts. Link below ↓', 'internfeel' );

		return array(
			'whatsapp_group'    => array(
				'label' => __( 'WhatsApp group (post once)', 'internfeel' ),
				'text'  => $group,
				'share' => 'https://wa.me/?text=' . rawurlencode( $group ),
			),
			'whatsapp_personal' => array(
				'label' => __( 'WhatsApp to a senior or alum', 'internfeel' ),
				'text'  => $personal,
				'share' => '',
			),
			'linkedin'          => array(
				'label' => __( 'LinkedIn post', 'internfeel' ),
				'text'  => $linkedin,
				'share' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode( $link ),
			),
			'instagram'         => array(
				'label' => __( 'Instagram story (add your link sticker)', 'internfeel' ),
				'text'  => $story,
				'share' => '',
			),
		);
	}

	/**
	 * The link as a QR code data URI: a PNG (easy to share from a phone), or an SVG without GD.
	 *
	 * @param string $link Link.
	 * @return array{uri: string, file: string} The data URI and a download file name; both '' without the library.
	 */
	public static function qr( string $link ): array {
		if ( ! class_exists( QRCode::class ) ) {
			return array(
				'uri'  => '',
				'file' => '',
			);
		}
		$png     = extension_loaded( 'gd' );
		$options = new QROptions(
			array(
				// This library version picks the output by outputType; outputInterface is only for custom ones.
				'outputType'       => $png ? QROutputInterface::GDIMAGE_PNG : QROutputInterface::MARKUP_SVG,
				'outputBase64'     => true,
				'imageTransparent' => false,
				'scale'            => 10,
				'quietzoneSize'    => 2,
			)
		);

		return array(
			'uri'  => (string) ( new QRCode( $options ) )->render( $link ),
			'file' => $png ? 'internfeel-ambassador-qr.png' : 'internfeel-ambassador-qr.svg',
		);
	}
}
