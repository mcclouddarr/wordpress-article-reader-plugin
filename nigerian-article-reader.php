<?php
/**
 * Plugin Name: Nigerian Multi-Language Article Reader (Free Edition)
 * Plugin URI: https://tiktalkhub.top
 * Description: Adds free text-to-speech functionality in Nigerian languages and AI-powered article summaries using open-source solutions
 * Version: 1.0.3
 * Author: Tosin Samuel Wealth
 * License: GPL v2 or later
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class NigerianArticleReader {

    public function __construct() {
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_generate_summary', array($this, 'generate_summary'));
        add_action('wp_ajax_nopriv_generate_summary', array($this, 'generate_summary'));
        add_action('wp_ajax_get_article_text', array($this, 'get_article_text'));
        add_action('wp_ajax_nopriv_get_article_text', array($this, 'get_article_text'));
        add_action('wp_ajax_generate_tts', array($this, 'generate_tts'));
        add_action('wp_ajax_nopriv_generate_tts', array($this, 'generate_tts'));
        add_filter('the_content', array($this, 'add_player_to_content'));
        register_activation_hook(__FILE__, array($this, 'activate'));
    }

    public function init() {
        $this->create_summary_cache_table();
    }

    public function activate() {
        $this->create_summary_cache_table();
    }

    public function create_summary_cache_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'article_summary_cache';
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            post_id bigint(20) NOT NULL,
            summary text NOT NULL,
            sentiment varchar(20) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY post_id (post_id)
        ) $charset_collate;";
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    public function enqueue_scripts() {
        if (is_single()) {
            wp_enqueue_script('nigerian-article-reader-js', plugin_dir_url(__FILE__) . 'assets/nigerian-article-reader.js', array('jquery'), '1.0.3', true);
            wp_enqueue_style('nigerian-article-reader-css', plugin_dir_url(__FILE__) . 'assets/nigerian-article-reader.css', array(), '1.0.3');

            wp_localize_script('nigerian-article-reader-js', 'nar_ajax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('nar_nonce'),
                'post_id' => get_the_ID(),
                'huggingface_api' => get_option('nar_huggingface_api', 'https://api-inference.huggingface.co/models/')
            ));
        }
    }

    public function add_player_to_content($content) {
        if (is_single() && in_the_loop() && is_main_query()) {
            $player_html = $this->get_player_html();
            return $player_html . $content;
        }
        return $content;
    }

    public function get_player_html() {
    $post_id = get_the_ID();
    $post_title = get_the_title();

    return '
    <div class="nar-container">
        <div class="nar-button-row">
            <button class="nar-listen-btn" id="narListenBtn">
                <span class="nar-btn-icon">🎵</span>
                Listen to Article
            </button>
            
            <button class="nar-summary-btn" id="narSummaryBtn">
                <span class="nar-summary-icon">🤖</span>
                Generate AI Summary ✨
            </button>
            
            <div class="nar-translate-wrapper">
                <button class="nar-translate-btn" id="narTranslateBtn">
                    <span class="nar-translate-icon">🌍</span>
                    Read in Local Language
                    <span class="nar-dropdown-arrow">▼</span>
                </button>
                <div class="nar-translate-dropdown" id="narTranslateDropdown">
                    <div class="nar-translate-option" data-lang="en" data-name="English">
                        <span class="nar-flag">🇬🇧</span>
                        English
                    </div>
                    <div class="nar-translate-option" data-lang="yo" data-name="Yoruba">
                        <span class="nar-flag">🇳🇬</span>
                        Yoruba
                    </div>
                    <div class="nar-translate-option" data-lang="ig" data-name="Igbo">
                        <span class="nar-flag">🇳🇬</span>
                        Igbo
                    </div>
                    <div class="nar-translate-option" data-lang="ha" data-name="Hausa">
                        <span class="nar-flag">🇳🇬</span>
                        Hausa
                    </div>
                </div>
            </div>
        </div>
        
        <div class="nar-translation-status" id="narTranslationStatus" style="display: none;">
            <div class="nar-translation-info">
                <span class="nar-current-lang" id="narCurrentLang">English</span>
                <button class="nar-reset-translation" id="narResetTranslation">
                    <span class="nar-reset-icon">↺</span>
                    Reset to Original
                </button>
            </div>
        </div>
        
        <div class="nar-player" id="narPlayer" style="display: none;">
            <div class="nar-player-header">
                <h4>' . esc_html(wp_trim_words($post_title, 8)) . '</h4>
                <span class="nar-volume-icon">🔊</span>
            </div>

            <div class="nar-language-section">
                <p>Select Language:</p>
                <div class="nar-language-options">
                    <button class="nar-lang-btn active" data-lang="en-NG">English (Nigeria)</button>
                    <button class="nar-lang-btn" data-lang="yo-NG">Yoruba</button>
                    <button class="nar-lang-btn" data-lang="ig-NG">Igbo</button>
                    <button class="nar-lang-btn" data-lang="pidgin">Pidgin English</button>
                    <button class="nar-lang-btn" data-lang="ha-NG">Hausa</button>
                </div>
            </div>
            
            <div class="nar-controls">
                <button class="nar-play-btn" id="narPlayBtn">
                    <span class="nar-play-icon">▶️</span> Play
                </button>
                <button class="nar-stop-btn" id="narStopBtn">
                    <span class="nar-stop-icon">⏹️</span> Stop
                </button>
            </div>
            
            <div class="nar-progress">
                <div class="nar-progress-bar" id="narProgressBar"></div>
            </div>
            
            <div class="nar-status" id="narStatus">Ready to play</div>
        </div>
    </div>
    
    <div class="nar-translation-overlay" id="narTranslationOverlay" style="display: none;">
        <div class="nar-translation-loading">
            <div class="nar-spinner"></div>
            <p>Translating to <span id="narTranslatingTo"></span>...</p>
        </div>
    </div>
    
    <div class="nar-modal" id="narSummaryModal" style="display: none;">
        <div class="nar-modal-content">
            <div class="nar-modal-header">
                <h3>🤖 AI Summary</h3>
                <span class="nar-modal-close" id="narModalClose">&times;</span>
            </div>
            <div class="nar-modal-body">
                <div class="nar-loading" id="narSummaryLoading">
                    <div class="nar-spinner"></div>
                    <p>Generating summary...</p>
                </div>
                <div class="nar-summary-content" id="narSummaryContent" style="display: none;">
                    <div class="nar-sentiment" id="narSentiment"></div>
                    <div class="nar-summary-text" id="narSummaryText"></div>
                    <div class="nar-summary-footer"></div>
                </div>
            </div>
        </div>
    </div>
    ';
}


    public function get_article_text() {
        check_ajax_referer('nar_nonce', 'nonce');
        
        $post_id = intval($_POST['post_id']);
        $post = get_post($post_id);
        
        if (!$post) {
            wp_die('Post not found');
        }
        
        $content = wp_strip_all_tags($post->post_content);
        $content = preg_replace('/\s+/', ' ', $content);
        $content = trim($content);
        $content = wp_trim_words($content, 150);
        
        wp_send_json_success(array(
            'text' => $content,
            'title' => $post->post_title
        ));
    }

    public function generate_tts() {
        check_ajax_referer('nar_nonce', 'nonce');
        
        $post_id = intval($_POST['post_id']);
        $lang = sanitize_text_field($_POST['lang']);
        $post = get_post($post_id);
        
        if (!$post) {
            wp_send_json_error(array('message' => 'post_not_found'));
        }
        
        $content = wp_strip_all_tags($post->post_content);
        $content = preg_replace('/\s+/', ' ', $content);
        $content = trim($content);
        $content = wp_trim_words($content, 150);
        
        $api_token = get_option('nar_huggingface_token', '');
        
        // For English and Pidgin, prefer browser TTS to save API quota
        if (($lang === 'en-NG' || $lang === 'pidgin') && get_option('nar_enable_browser_tts', 1)) {
            wp_send_json_error(array('message' => 'use_browser_tts'));
        }
        
        // If no API token, force browser TTS
        if (empty($api_token)) {
            wp_send_json_error(array('message' => 'use_browser_tts'));
        }
        
        // Cache lookup
        $cache_key = '_nar_audio_' . $lang . '_' . md5(substr($content, 0, 100));
        $audio_data = get_post_meta($post_id, $cache_key, true);
        if ($audio_data && !empty($audio_data)) {
            wp_send_json_success(array('audio' => $audio_data));
            return;
        }

        $audio_data = $this->generate_audio_with_fallbacks($content, $lang, $api_token);
        
        if ($audio_data) {
            update_post_meta($post_id, $cache_key, $audio_data);
            wp_send_json_success(array('audio' => $audio_data));
        } else {
            wp_send_json_error(array('message' => 'use_browser_tts'));
        }
    }

    private function generate_audio_with_fallbacks($text, $lang, $token) {
        $models_to_try = $this->get_tts_models_for_language($lang);
        
        foreach ($models_to_try as $model_info) {
            $translated_text = $text;
            
            // Translate if needed
            if ($model_info['needs_translation'] && $lang !== 'en-NG') {
                $translated_text = $this->translate_text($text, $lang, $token);
                if (!$translated_text) {
                    $this->log_debug("Translation failed for $lang, using original text");
                    $translated_text = $text; // Use original if translation fails
                }
            }
            
            $audio_data = $this->call_huggingface_tts($model_info['model'], $translated_text, $token);
            if ($audio_data) {
                $this->log_debug("TTS success with model: " . $model_info['model']);
                return $audio_data;
            }
            
            $this->log_debug("TTS failed with model: " . $model_info['model']);
        }
        
        return false;
    }

    private function get_tts_models_for_language($lang) {
        $models = array();
        
        switch ($lang) {
            case 'yo-NG':
                $models = array(
                    array('model' => 'facebook/mms-tts-yor', 'needs_translation' => true),
                    array('model' => 'microsoft/speecht5_tts', 'needs_translation' => false), // Fallback
                );
                break;
            case 'ig-NG':
                $models = array(
                    array('model' => 'facebook/mms-tts-ibo', 'needs_translation' => true),
                    array('model' => 'microsoft/speecht5_tts', 'needs_translation' => false),
                );
                break;
            case 'ha-NG':
                $models = array(
                    array('model' => 'facebook/mms-tts-hau', 'needs_translation' => true),
                    array('model' => 'microsoft/speecht5_tts', 'needs_translation' => false),
                );
                break;
            case 'pidgin':
                $models = array(
                    array('model' => 'facebook/mms-tts-eng', 'needs_translation' => false), // Use English model for Pidgin
                );
                break;
            default: // en-NG
                $models = array(
                    array('model' => 'facebook/mms-tts-eng', 'needs_translation' => false),
                    array('model' => 'microsoft/speecht5_tts', 'needs_translation' => false),
                );
        }
        
        return $models;
    }

    private function translate_text($text, $target_lang, $token) {
        $translation_models = array(
            'yo-NG' => array('Helsinki-NLP/opus-mt-en-yo', 'facebook/nllb-200-distilled-600M'),
            'ig-NG' => array('Helsinki-NLP/opus-mt-en-ig', 'facebook/nllb-200-distilled-600M'),
            'ha-NG' => array('Helsinki-NLP/opus-mt-en-ha', 'facebook/nllb-200-distilled-600M'),
        );
        
        if (!isset($translation_models[$target_lang])) {
            return false;
        }
        
        foreach ($translation_models[$target_lang] as $model) {
            $translated = $this->call_huggingface_translation($model, $text, $token, $target_lang);
            if ($translated) {
                return $translated;
            }
        }
        
        return false;
    }

    private function call_huggingface_translation($model, $text, $token, $target_lang = '') {
        $url = "https://api-inference.huggingface.co/models/" . $model;
        
        // Prepare data based on model type
        if (strpos($model, 'nllb') !== false) {
            // NLLB model format
            $lang_codes = array(
                'yo-NG' => 'yor_Latn',
                'ig-NG' => 'ibo_Latn', 
                'ha-NG' => 'hau_Latn'
            );
            $target_code = isset($lang_codes[$target_lang]) ? $lang_codes[$target_lang] : 'eng_Latn';
            
            $data = array(
                'inputs' => substr($text, 0, 800),
                'parameters' => array(
                    'src_lang' => 'eng_Latn',
                    'tgt_lang' => $target_code
                )
            );
        } else {
            // Helsinki-NLP model format
            $data = array('inputs' => substr($text, 0, 800));
        }
        
        $args = array(
            'body' => json_encode($data),
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 45
        );
        
        $response = wp_remote_post($url, $args);
        
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            
            // Handle different response formats
            if (isset($body[0]['translation_text'])) {
                return $body[0]['translation_text'];
            } elseif (isset($body[0]['generated_text'])) {
                return $body[0]['generated_text'];
            }
        }
        
        $this->log_debug("Translation failed for model: $model, Response: " . wp_remote_retrieve_body($response));
        return false;
    }

    private function call_huggingface_tts($model, $text, $token) {
        $url = "https://api-inference.huggingface.co/models/" . $model;
        $data = array('inputs' => substr($text, 0, 600)); // Limit text length for TTS
        
        $args = array(
            'body' => json_encode($data),
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 60
        );

        $this->log_debug("Attempting TTS with model: $model");
        
        $response = wp_remote_post($url, $args);
        
        if (is_wp_error($response)) {
            $this->log_debug("WP_Error: " . $response->get_error_message());
            return false;
        }
        
        $http_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        $this->log_debug("TTS API response: HTTP Code $http_code");

        if ($http_code !== 200) {
            $this->log_debug("TTS failed: " . $body);
            return false;
        }
        
        // Check if response is actually audio data
        $content_type = wp_remote_retrieve_header($response, 'content-type');
        if (strpos($content_type, 'audio') === false && strpos($content_type, 'application/octet-stream') === false) {
            $this->log_debug("Invalid content type: $content_type");
            return false;
        }
        
        return base64_encode($body);
    }
    
    private function log_debug($message) {
        $log_file = WP_CONTENT_DIR . '/nar-tts-debug.log';
        $timestamp = date("Y-m-d H:i:s");
        file_put_contents($log_file, "[$timestamp] $message\n", FILE_APPEND | LOCK_EX);
    }

    public function generate_summary() {
        check_ajax_referer('nar_nonce', 'nonce');
        
        $post_id = intval($_POST['post_id']);
        $post = get_post($post_id);
        
        if (!$post) {
            wp_die('Post not found');
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'article_summary_cache';
        
        $cached_summary = $wpdb->get_row($wpdb->prepare(
            "SELECT summary, sentiment FROM $table_name WHERE post_id = %d",
            $post_id
        ));
        
        if ($cached_summary) {
            wp_send_json_success(array(
                'summary' => $cached_summary->summary,
                'sentiment' => $cached_summary->sentiment
            ));
            return;
        }
        
        $content = wp_strip_all_tags($post->post_content);
        $content = wp_trim_words($content, 400);
        
        $summary_result = $this->try_free_ai_services($content);
        
        if ($summary_result) {
            $wpdb->insert(
                $table_name,
                array(
                    'post_id' => $post_id,
                    'summary' => $summary_result['summary'],
                    'sentiment' => $summary_result['sentiment']
                )
            );
            
            wp_send_json_success($summary_result);
        } else {
            $fallback_summary = $this->create_extractive_summary($content);
            wp_send_json_success($fallback_summary);
        }
    }

    private function try_free_ai_services($content) {
        $hf_result = $this->try_huggingface_summary($content);
        if ($hf_result) return $hf_result;
        
        return $this->create_extractive_summary($content);
    }

    private function try_huggingface_summary($content) {
        $api_token = get_option('nar_huggingface_token', '');
        
        if (empty($api_token)) {
            return false;
        }
        
        $models = array(
            'facebook/bart-large-cnn',
            'sshleifer/distilbart-cnn-12-6',
            'google/pegasus-xsum',
            'Falconsai/text_summarization'
        );
        
        foreach ($models as $model) {
            $result = $this->call_huggingface_api($model, $content, $api_token);
            if ($result) {
                return array(
                    'summary' => $result,
                    'sentiment' => $this->analyze_sentiment($result)
                );
            }
        }
        
        return false;
    }

    private function call_huggingface_api($model, $content, $token) {
        $url = "https://api-inference.huggingface.co/models/" . $model;
        
        $data = array(
            'inputs' => substr($content, 0, 1000),
            'parameters' => array(
                'max_length' => 150,
                'min_length' => 50,
                'do_sample' => false
            )
        );
        
        $args = array(
            'body' => json_encode($data),
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 30
        );
        
        $response = wp_remote_post($url, $args);
        
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = wp_remote_retrieve_body($response);
            $result = json_decode($body, true);
            
            if (isset($result[0]['summary_text'])) {
                return $result[0]['summary_text'];
            } elseif (isset($result[0]['generated_text'])) {
                return $result[0]['generated_text'];
            }
        }
        
        return false;
    }

    private function create_extractive_summary($content) {
        $sentences = preg_split('/[.!?]+/', $content);
        $sentences = array_filter(array_map('trim', $sentences));
        
        if (count($sentences) <= 3) {
            return array(
                'summary' => $content,
                'sentiment' => $this->analyze_sentiment($content)
            );
        }
        
        // Calculate word frequency
        $word_freq = array();
        $all_words = str_word_count(strtolower($content), 1);
        
        foreach ($all_words as $word) {
            if (strlen($word) > 3) {
                $word_freq[$word] = isset($word_freq[$word]) ? $word_freq[$word] + 1 : 1;
            }
        }
        
        // Score sentences
        $sentence_scores = array();
        foreach ($sentences as $i => $sentence) {
            $words = str_word_count(strtolower($sentence), 1);
            $score = 0;
            
            foreach ($words as $word) {
                if (isset($word_freq[$word])) {
                    $score += $word_freq[$word];
                }
            }
            
            // Boost early sentences
            if ($i < 2) $score *= 1.5;
            
            $sentence_scores[$i] = $score;
        }
        
        // Get top sentences
        arsort($sentence_scores);
        $top_sentences = array_slice(array_keys($sentence_scores), 0, 3, true);
        sort($top_sentences);
        
        $summary_sentences = array();
        foreach ($top_sentences as $index) {
            $summary_sentences[] = trim($sentences[$index]);
        }
        
        $summary = implode('. ', $summary_sentences) . '.';
        
        return array(
            'summary' => $summary,
            'sentiment' => $this->analyze_sentiment($summary)
        );
    }
    
    private function analyze_sentiment($text) {
        $positive_words = array('good', 'great', 'excellent', 'positive', 'success', 'improve', 'better', 'increase', 'growth', 'progress', 'achievement', 'benefit', 'effective', 'efficient', 'wonderful', 'amazing', 'fantastic', 'outstanding');
        $negative_words = array('bad', 'poor', 'negative', 'failure', 'worse', 'decrease', 'decline', 'problem', 'issue', 'crisis', 'concern', 'risk', 'danger', 'threat', 'terrible', 'awful', 'horrible', 'disappointing');
        
        $text_lower = strtolower($text);
        $positive_count = 0;
        $negative_count = 0;
        
        foreach ($positive_words as $word) {
            $positive_count += substr_count($text_lower, $word);
        }
        
        foreach ($negative_words as $word) {
            $negative_count += substr_count($text_lower, $word);
        }
        
        if ($positive_count > $negative_count) {
            return 'Positive';
        } elseif ($negative_count > $positive_count) {
            return 'Negative';
        } else {
            return 'Neutral';
        }
    }
}

// Initialize the plugin
new NigerianArticleReader();

// Admin settings page
add_action('admin_menu', 'nar_admin_menu');

function nar_admin_menu() {
    add_options_page(
        'Nigerian Article Reader Settings',
        'Article Reader',
        'manage_options',
        'nigerian-article-reader',
        'nar_admin_page'
    );
}

function nar_admin_page() {
    if (isset($_POST['submit'])) {
        update_option('nar_huggingface_token', sanitize_text_field($_POST['huggingface_token']));
        update_option('nar_enable_browser_tts', isset($_POST['enable_browser_tts']) ? 1 : 0);
        update_option('nar_enable_local_ai', isset($_POST['enable_local_ai']) ? 1 : 0);
        echo '<div class="notice notice-success"><p>Settings saved!</p></div>';
    }
    
    $hf_token = get_option('nar_huggingface_token', '');
    $browser_tts = get_option('nar_enable_browser_tts', 1);
    $local_ai = get_option('nar_enable_local_ai', 1);
    ?>
    <div class="wrap">
        <h1>Nigerian Article Reader Settings (Free Edition)</h1>
        
        <div class="notice notice-info">
            <p><strong>💰 Completely Free Solution!</strong> This plugin prioritizes free technologies with smart fallbacks:</p>
            <ul>
                <li>🎵 <strong>Browser Web Speech API</strong> for text-to-speech (works offline, supports Nigerian languages if available on device)</li>
                <li>🤖 <strong>Hugging Face Free Tier</strong> for AI summarization and Meta's MMS TTS models (optional but recommended)</li>
                <li>⚡ <strong>Local algorithms</strong> as fallback for summarization</li>
            </ul>
            <p><strong>Language Support:</strong></p>
            <ul>
                <li><strong>English & Pidgin:</strong> Browser TTS (free, works offline)</li>
                <li><strong>Yoruba, Igbo, Hausa:</strong> Meta's MMS models via Hugging Face (free tier) + Browser TTS fallback</li>
                <li><strong>Smart Fallback:</strong> Always falls back to browser TTS if API fails</li>
            </ul>
        </div>
        
        <div class="notice notice-warning">
            <p><strong>🔧 Troubleshooting Nigerian Languages:</strong></p>
            <ul>
                <li>If languages fall back to English, ensure your device/browser has Nigerian language packs installed</li>
                <li>For Windows: Go to Settings > Time & Language > Language > Add Nigerian languages</li>
                <li>For Android: Settings > System > Languages & input > Add Yoruba/Igbo/Hausa</li>
                <li>For iOS: Settings > General > Language & Region > Add Language</li>
                <li>Chrome and Edge have the best support for Nigerian languages</li>
            </ul>
        </div>
        
        <form method="post" action="">
            <h2>🤖 AI Summary and TTS Settings</h2>
            <table class="form-table">
                <tr>
                    <th scope="row">Hugging Face API Token</th>
                    <td>
                        <input type="text" name="huggingface_token" value="<?php echo esc_attr($hf_token); ?>" size="50" />
                        <p class="description">
                            <strong>Optional but recommended:</strong> Enables Meta's MMS TTS models for better Nigerian language support. 
                            Get a free token from <a href="https://huggingface.co/settings/tokens" target="_blank">Hugging Face</a>.
                            <br><strong>Free tier limits:</strong> 1,000 requests/month per model.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Enable Local AI Processing</th>
                    <td>
                        <input type="checkbox" name="enable_local_ai" value="1" <?php checked($local_ai, 1); ?> />
                        <label>Use local extractive summarization as fallback</label>
                        <p class="description">Completely free, works offline, no API calls needed.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Enable Browser TTS Fallback</th>
                    <td>
                        <input type="checkbox" name="enable_browser_tts" value="1" <?php checked($browser_tts, 1); ?> />
                        <label>Use browser TTS as primary/fallback method</label>
                        <p class="description">
                            <strong>Recommended:</strong> Free, works offline, supports Nigerian languages if installed on user's device.
                            Quality depends on user's browser and installed language packs.
                        </p>
                    </td>
                </tr>
            </table>
            
            <h3>🌍 Language Support Status</h3>
            <table class="widefat">
                <thead>
                    <tr>
                        <th>Language</th>
                        <th>Browser TTS</th>
                        <th>Hugging Face MMS</th>
                        <th>Translation Required</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>English (Nigeria)</strong></td>
                        <td>✅ Excellent</td>
                        <td>✅ Available</td>
                        <td>❌ No</td>
                    </tr>
                    <tr>
                        <td><strong>Yoruba</strong></td>
                        <td>⚠️ Device dependent</td>
                        <td>✅ Available</td>
                        <td>✅ Yes</td>
                    </tr>
                    <tr>
                        <td><strong>Igbo</strong></td>
                        <td>⚠️ Device dependent</td>
                        <td>✅ Available</td>
                        <td>✅ Yes</td>
                    </tr>
                    <tr>
                        <td><strong>Hausa</strong></td>
                        <td>⚠️ Device dependent</td>
                        <td>✅ Available</td>
                        <td>✅ Yes</td>
                    </tr>
                    <tr>
                        <td><strong>Pidgin English</strong></td>
                        <td>✅ Good (as Nigerian English)</td>
                        <td>⚠️ Limited</td>
                        <td>❌ No</td>
                    </tr>
                </tbody>
            </table>
            
            <?php submit_button(); ?>
        </form>
        
        <div class="notice notice-success">
            <p><strong>💡 Pro Tips for Best Results:</strong></p>
            <ul>
                <li>Enable browser TTS fallback for maximum compatibility</li>
                <li>Users should install Nigerian language packs on their devices for best browser TTS quality</li>
                <li>Hugging Face API provides more consistent quality but has monthly limits</li>
                <li>The plugin automatically tries API first, then falls back to browser TTS</li>
                <li>Check the debug log at <code>/wp-content/nar-tts-debug.log</code> for troubleshooting</li>
            </ul>
        </div>
    </div>
    <?php
}