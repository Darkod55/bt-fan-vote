<?php

declare(strict_types=1);

namespace BlackTartan\FanVote\Frontend;

defined('ABSPATH') || exit;

/**
 * Thin client for local testing. The campaign UI will move to a BlockStudio
 * block (Alpine + Tailwind in the Sage theme) that calls the same bt/v1 API.
 */
final class Shortcode
{
    private bool $configured = false;

    private string $shareTemplate = '';

    public function __construct(private int $limit)
    {
    }

    public function hooks(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'registerAssets']);
        add_shortcode('bt_fan_vote', [$this, 'render']);
    }

    public function registerAssets(): void
    {
        wp_register_style(
            'bt-fan-vote',
            BT_FAN_VOTE_URL . 'assets/css/fan-vote.css',
            [],
            BT_FAN_VOTE_VERSION
        );
        wp_register_script(
            'bt-fan-vote',
            BT_FAN_VOTE_URL . 'assets/js/fan-vote.js',
            [],
            BT_FAN_VOTE_VERSION,
            true
        );
    }

    /**
     * @param array<string,string>|string $atts
     */
    public function render(array|string $atts = []): string
    {
        $this->enqueue();

        ob_start();
        ?>
        <div class="bt-fan-vote" data-bt-fan-vote data-share-template="<?php echo esc_attr($this->shareTemplate()); ?>">
            <p><?php esc_html_e('Loading the lineup vote…', 'bt-fan-vote'); ?></p>
            <noscript>
                <p><?php esc_html_e('Voting on this page needs JavaScript.', 'bt-fan-vote'); ?></p>
            </noscript>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    private function enqueue(): void
    {
        if (!wp_style_is('bt-fan-vote', 'registered') || !wp_script_is('bt-fan-vote', 'registered')) {
            $this->registerAssets();
        }
        $this->maybeEnqueuePoppins();
        wp_enqueue_style('bt-fan-vote');
        wp_enqueue_script('bt-fan-vote');
        if ($this->configured) {
            return;
        }
        $this->configured = true;

        $config = [
            'nonce' => wp_create_nonce('wp_rest'),
            'limit' => $this->limit,
            'endpoints' => [
                'session' => rest_url('bt/v1/session'),
                'logout' => rest_url('bt/v1/session/logout'),
                'vote' => rest_url('bt/v1/vote'),
                'nominate' => rest_url('bt/v1/nominate'),
                'suggest' => rest_url('bt/v1/suggest'),
                'leaderboard' => rest_url('bt/v1/leaderboard'),
            ],
            'shareTemplate' => $this->shareTemplate(),
            'i18n' => [
                'titleLead' => __('You pick', 'bt-fan-vote'),
                'titleAccent' => __('the lineup.', 'bt-fan-vote'),
                'intro' => __('Which artist would you love to see? Vote for a favourite or nominate someone new. Your email has ten votes for the whole campaign.', 'bt-fan-vote'),
                'heading' => __('Most wanted', 'bt-fan-vote'),
                'emailLabel' => __('Email address', 'bt-fan-vote'),
                'emailPlaceholder' => __('you@example.com', 'bt-fan-vote'),
                'consent' => __('Store my email so Black Tartan can enforce the ten-vote limit for this campaign.', 'bt-fan-vote'),
                'continue' => __('Continue', 'bt-fan-vote'),
                'votesLeft' => __('%1$s votes left', 'bt-fan-vote'),
                'voteLeft' => __('1 vote left', 'bt-fan-vote'),
                'noneLeft' => __('No votes left', 'bt-fan-vote'),
                'forEmail' => __('for %1$s', 'bt-fan-vote'),
                'logout' => __('Use a different email', 'bt-fan-vote'),
                'vote' => __('+ Vote', 'bt-fan-vote'),
                'voteCount' => __('1 vote', 'bt-fan-vote'),
                'votesCount' => __('%1$s votes', 'bt-fan-vote'),
                'missing' => __('Missing someone?', 'bt-fan-vote'),
                'nominateHelp' => __('Nominate an artist who is not listed. A new name does not use one of your votes. It waits for review, and starts with five votes when it is approved. Nominating someone already listed just votes for them.', 'bt-fan-vote'),
                'nominatePlaceholder' => __('Enter artist or band name', 'bt-fan-vote'),
                'nominate' => __('+ Nominate artist', 'bt-fan-vote'),
                'needEmail' => __('Enter your email to vote.', 'bt-fan-vote'),
                'checkInbox' => __('Check your inbox', 'bt-fan-vote'),
                'checkInboxHelp' => __('We sent a one-time link to %1$s. It expires in about 45 minutes and brings you back to this page.', 'bt-fan-vote'),
                'resend' => __('Resend link', 'bt-fan-vote'),
                'resendWait' => __('Resend in %1$s s', 'bt-fan-vote'),
                'linkInvalid' => __('This link is no longer valid. Enter your email and we will send a new one.', 'bt-fan-vote'),
                'differentEmail' => __('Use a different email', 'bt-fan-vote'),
                'yourVotes' => __('Your votes', 'bt-fan-vote'),
                'noVotesYet' => __('No votes yet', 'bt-fan-vote'),
                'voteLine' => __('%1$s x%2$s', 'bt-fan-vote'),
                'nominatedMark' => __('nominated', 'bt-fan-vote'),
                'hiddenArtist' => __('Hidden artist', 'bt-fan-vote'),
                'shareHeading' => __('Share your picks', 'bt-fan-vote'),
                'shareFacebook' => __('Facebook', 'bt-fan-vote'),
                'shareLinkedIn' => __('LinkedIn', 'bt-fan-vote'),
                'shareInstagram' => __('Instagram', 'bt-fan-vote'),
                'shareNative' => __('Share', 'bt-fan-vote'),
                'shareCopy' => __('Copy my votes', 'bt-fan-vote'),
                'shareFacebookLabel' => __('Share on Facebook', 'bt-fan-vote'),
                'shareLinkedInLabel' => __('Share on LinkedIn', 'bt-fan-vote'),
                'shareInstagramLabel' => __('Share on Instagram', 'bt-fan-vote'),
                'shareNativeLabel' => __('Share your picks', 'bt-fan-vote'),
                'shareCopyLabel' => __('Copy my votes', 'bt-fan-vote'),
                'shareTitle' => __('You Pick The Lineup', 'bt-fan-vote'),
                'sharePasteToast' => __('Text copied, paste it into your post', 'bt-fan-vote'),
                'shareInstagramToast' => __('Text copied. Paste it into an Instagram post or story.', 'bt-fan-vote'),
                'shareCopiedToast' => __('Votes copied.', 'bt-fan-vote'),
                'shareCopyFailed' => __('Could not copy the text.', 'bt-fan-vote'),
                'voted' => __('Vote added for %1$s.', 'bt-fan-vote'),
                'nominated' => __('%1$s nominated.', 'bt-fan-vote'),
                'submitted' => __('%1$s submitted for review. We will email you when it is on the board.', 'bt-fan-vote'),
                'waiting' => __('Your vote for %1$s is waiting for review.', 'bt-fan-vote'),
                'waitingMark' => __('waiting for review', 'bt-fan-vote'),
                'didYouMean' => __('Did you mean', 'bt-fan-vote'),
                'voteFor' => __('Yes, vote for %1$s', 'bt-fan-vote'),
                'nominateAnyway' => __('No, nominate "%1$s"', 'bt-fan-vote'),
                'existing' => __('Existing artist %1$s received your vote.', 'bt-fan-vote'),
                'working' => __('Working…', 'bt-fan-vote'),
                'failed' => __('Something went wrong. Try again.', 'bt-fan-vote'),
            ],
        ];

        wp_add_inline_script(
            'bt-fan-vote',
            'window.btFanVote = ' . wp_json_encode($config) . ';',
            'before'
        );
    }

    /**
     * Filter `bt_fan_vote_share_text`. %1$s is the artist list, %2$s is the page URL.
     * The same string is written to data-share-template on the shortcode.
     */
    private function shareTemplate(): string
    {
        if ($this->shareTemplate !== '') {
            return $this->shareTemplate;
        }

        $template = (string) apply_filters(
            'bt_fan_vote_share_text',
            __(ShareText::DEFAULT_TEMPLATE, 'bt-fan-vote')
        );
        $this->shareTemplate = $template !== '' ? $template : ShareText::DEFAULT_TEMPLATE;

        return $this->shareTemplate;
    }

    /**
     * Poppins is not loaded from Google by default. The site stylesheet
     * usually already provides it. Return true from `bt_fan_vote_enqueue_poppins`
     * to load weights 400 and 700, and only when no queued style already
     * mentions Poppins.
     */
    private function maybeEnqueuePoppins(): void
    {
        $enqueue = apply_filters('bt_fan_vote_enqueue_poppins', false);
        if ($enqueue !== true || $this->poppinsAlreadyPresent()) {
            return;
        }

        wp_enqueue_style(
            'bt-fan-vote-poppins',
            'https://fonts.googleapis.com/css2?family=Poppins:wght@400;700&display=swap',
            [],
            null
        );
    }

    private function poppinsAlreadyPresent(): bool
    {
        if (!function_exists('wp_styles')) {
            return false;
        }

        $styles = wp_styles();
        if (!$styles instanceof \WP_Styles) {
            return false;
        }

        $handles = array_unique(array_merge(
            $styles->queue,
            array_keys($styles->registered)
        ));
        foreach ($handles as $handle) {
            $handle = (string) $handle;
            if (stripos($handle, 'poppins') !== false) {
                return true;
            }
            $registered = $styles->registered[$handle] ?? null;
            $src = is_object($registered) ? (string) $registered->src : '';
            if ($src !== '' && stripos($src, 'poppins') !== false) {
                return true;
            }
        }

        return false;
    }
}
