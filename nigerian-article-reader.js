jQuery(document).ready(function($) {
    let currentUtterance = null;
    let isPlaying = false;
    let selectedLanguage = 'en-NG';
    let originalContent = null;
    let currentTranslationLang = 'en';
    let isTranslated = false;

    // Language mapping for browser TTS
    const languageMap = {
        'en-NG': 'en-NG',
        'yo-NG': 'yo-NG',
        'ig-NG': 'ig-NG',
        'ha-NG': 'ha-NG',
        'pidgin': 'en-NG'
    };

    // Google Translate language codes
    const translateLangMap = {
        'yo': 'Yoruba',
        'ha': 'Hausa', 
        'ig': 'Igbo',
        'en': 'English'
    };

    // Check browser TTS support for languages
    function checkBrowserLanguageSupport() {
        if (!('speechSynthesis' in window)) {
            return {};
        }

        const voices = speechSynthesis.getVoices();
        const supportedLangs = {};

        Object.keys(languageMap).forEach(lang => {
            const mappedLang = languageMap[lang];
            const hasVoice = voices.some(voice =>
                voice.lang.startsWith(mappedLang.split('-')[0]) ||
                voice.lang === mappedLang ||
                voice.lang === 'en-US' ||
                voice.lang === 'en-GB'
            );
            supportedLangs[lang] = hasVoice;
        });

        return supportedLangs;
    }

    // Update language button states based on support
    function updateLanguageButtonStates() {
        const supportedLangs = checkBrowserLanguageSupport();

        $('.nar-lang-btn').each(function() {
            const lang = $(this).data('lang');
            if (!supportedLangs[lang] && lang !== 'en-NG') {
                $(this).addClass('nar-lang-limited');
                $(this).attr('title', 'Limited support - may fall back to English');
                $(this).attr('aria-label', `Select ${lang} language (limited support, may fall back to English)`);
            } else {
                $(this).attr('aria-label', `Select ${lang} language`);
            }
        });
    }

    // Wait for voices to load
    if ('speechSynthesis' in window) {
        speechSynthesis.onvoiceschanged = updateLanguageButtonStates;
        updateLanguageButtonStates();
    }

    // Store original content on page load
    $(document).ready(function() {
        originalContent = $('.entry-content, .post-content, .content, article .content, .single-post .content').first().html();
        if (!originalContent) {
            // Fallback: try to find main content area
            originalContent = $('main').html() || $('.main').html() || $('#main').html();
        }
    });

    // Listen button click
    $('#narListenBtn').click(function() {
        $('#narPlayer').slideToggle();
        $(this).attr('aria-expanded', $('#narPlayer').is(':visible'));
    });

    // Translation button and dropdown
    $('#narTranslateBtn').click(function(e) {
        e.stopPropagation();
        const dropdown = $('#narTranslateDropdown');
        const isVisible = dropdown.is(':visible');
        
        if (isVisible) {
            dropdown.hide().removeClass('show');
            $(this).removeClass('active');
        } else {
            dropdown.show().addClass('show');
            $(this).addClass('active');
        }
    });

    // Close dropdown when clicking outside
    $(document).click(function(e) {
        if (!$(e.target).closest('.nar-translate-wrapper').length) {
            $('#narTranslateDropdown').hide().removeClass('show');
            $('#narTranslateBtn').removeClass('active');
        }
    });

    // Translation option selection
    $('.nar-translate-option').click(function() {
        const lang = $(this).data('lang');
        const langName = $(this).data('name');
        
        $('#narTranslateDropdown').hide().removeClass('show');
        $('#narTranslateBtn').removeClass('active');
        
        if (lang === 'en') {
            resetTranslation();
        } else {
            translatePage(lang, langName);
        }
    });

    // Reset translation button
    $('#narResetTranslation').click(function() {
        resetTranslation();
    });

    function translatePage(targetLang, langName) {
        // Show loading overlay
        $('#narTranslatingTo').text(langName);
        $('#narTranslationOverlay').fadeIn(300);
        
        // Find the main content area
        const contentSelectors = [
            '.entry-content',
            '.post-content', 
            '.content',
            'article .content',
            '.single-post .content',
            'main',
            '.main',
            '#main'
        ];
        
        let $contentArea = null;
        for (let selector of contentSelectors) {
            $contentArea = $(selector).first();
            if ($contentArea.length && $contentArea.text().trim().length > 100) {
                break;
            }
        }
        
        if (!$contentArea || !$contentArea.length) {
            $('#narTranslationOverlay').fadeOut(300);
            alert('Could not find content area to translate');
            return;
        }
        
        // Store original content if not already stored
        if (!originalContent) {
            originalContent = $contentArea.html();
        }
        
        // Create Google Translate iframe (hidden method)
        const translateUrl = `https://translate.google.com/translate?sl=en&tl=${targetLang}&u=${encodeURIComponent(window.location.href)}`;
        
        // Alternative method: Use Google Translate Widget approach
        if (!window.googleTranslateElementInit) {
            // Load Google Translate script
            const script = document.createElement('script');
            script.src = 'https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';
            
            window.googleTranslateElementInit = function() {
                new google.translate.TranslateElement({
                    pageLanguage: 'en',
                    includedLanguages: 'yo,ha,ig,en',
                    layout: google.translate.TranslateElement.InlineLayout.SIMPLE,
                    autoDisplay: false
                }, 'google_translate_element');
                
                // Trigger translation after widget loads
                setTimeout(() => {
                    triggerGoogleTranslation(targetLang, langName);
                }, 1000);
            };
            
            document.head.appendChild(script);
            
            // Create hidden Google Translate element
            if (!$('#google_translate_element').length) {
                $('body').append('<div id="google_translate_element" style="display: none;"></div>');
            }
        } else {
            triggerGoogleTranslation(targetLang, langName);
        }
    }
    
    function triggerGoogleTranslation(targetLang, langName) {
        // Use direct Google Translate approach
        fetchTranslation(targetLang, langName);
    }
    
    function fetchTranslation(targetLang, langName) {
        // Find content area and get text
        const contentSelectors = [
            '.entry-content',
            '.post-content', 
            '.content',
            'article .content',
            '.single-post .content',
            'main',
            '.main',
            '#main'
        ];
        
        let $contentArea = null;
        for (let selector of contentSelectors) {
            $contentArea = $(selector).first();
            if ($contentArea.length && $contentArea.text().trim().length > 100) {
                break;
            }
        }
        
        if (!$contentArea || !$contentArea.length) {
            $('#narTranslationOverlay').fadeOut(300);
            alert('Could not find content area to translate');
            return;
        }
        
        const textToTranslate = $contentArea.text().trim();
        
        if (!textToTranslate) {
            $('#narTranslationOverlay').fadeOut(300);
            alert('No content found to translate');
            return;
        }
        
        // Store original content if not already stored
        if (!originalContent) {
            originalContent = $contentArea.html();
        }
        
        // Use Google Translate redirect method (most reliable)
        const translateUrl = `https://translate.google.com/translate?sl=en&tl=${targetLang}&u=${encodeURIComponent(window.location.href)}`;
        
        // Hide overlay and redirect
        $('#narTranslationOverlay').fadeOut(300);
        window.open(translateUrl, '_blank');
    }
    
    function showTranslationStatus(langName) {
        $('#narCurrentLang').text(`Translated to ${langName}`);
        $('#narTranslationStatus').slideDown(300);
    }
    
    function resetTranslation() {
        if (originalContent && isTranslated) {
            // Restore original content
            const $contentArea = $('.entry-content, .post-content, .content, article .content, .single-post .content').first();
            $contentArea.html(originalContent);
            
            // Hide translation status
            $('#narTranslationStatus').slideUp(300);
            
            // Reset Google Translate if active
            const translateSelect = $('#google_translate_element select');
            if (translateSelect.length) {
                translateSelect.val('en|en').trigger('change');
            }
            
            currentTranslationLang = 'en';
            isTranslated = false;
        }
    }
    // -------------------------------
    // Removed all translation button code here
    // -------------------------------

    // Language selection for TTS
    $('.nar-lang-btn').click(function() {
        $('.nar-lang-btn').removeClass('active');
        $(this).addClass('active');
        selectedLanguage = $(this).data('lang');

        if (isPlaying) {
            stopPlayback();
        }
    });

    // Play button
    $('#narPlayBtn').click(function() {
        if (isPlaying) {
            pausePlayback();
        } else {
            startPlayback();
        }
    });

    // Stop button
    $('#narStopBtn').click(function() {
        stopPlayback();
    });

    function startPlayback() {
        $('#narStatus').text('Loading...');
        $('.nar-progress-bar').css('width', '0%');

        $.ajax({
            url: nar_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'get_article_text',
                post_id: nar_ajax.post_id,
                nonce: nar_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    tryApiTts(response.data.text);
                } else {
                    $('#narStatus').text('Error loading article');
                }
            },
            error: function() {
                $('#narStatus').text('Error loading article');
            }
        });
    }

    function tryApiTts(text) {
        $.ajax({
            url: nar_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'generate_tts',
                post_id: nar_ajax.post_id,
                lang: selectedLanguage,
                nonce: nar_ajax.nonce
            },
            success: function(response) {
                if (response.success && response.data.audio) {
                    playApiAudio(response.data.audio);
                } else {
                    playBrowserTts(text);
                }
            },
            error: function() {
                playBrowserTts(text);
            }
        });
    }

    function playApiAudio(audioData) {
        try {
            const audioBlob = new Blob([Uint8Array.from(atob(audioData), c => c.charCodeAt(0))], { type: 'audio/wav' });
            const audioUrl = URL.createObjectURL(audioBlob);
            const audio = new Audio(audioUrl);

            audio.oncanplay = function() {
                $('#narStatus').text('Playing via API');
                isPlaying = true;
                $('#narPlayBtn .nar-play-icon').text('⏸️');
                $('#narPlayBtn').contents().filter(function() {
                    return this.nodeType === 3;
                }).first().replaceWith(' Pause');
                updateProgressBar(audio);
            };

            audio.onended = function() {
                stopPlayback();
                URL.revokeObjectURL(audioUrl);
            };

            audio.onerror = function() {
                URL.revokeObjectURL(audioUrl);
                $('#narStatus').text('Error playing audio');
                getArticleTextForBrowserTts();
            };

            audio.play();

        } catch (error) {
            $('#narStatus').text('Error processing audio');
            getArticleTextForBrowserTts();
        }
    }

    function getArticleTextForBrowserTts() {
        $.ajax({
            url: nar_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'get_article_text',
                post_id: nar_ajax.post_id,
                nonce: nar_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    playBrowserTts(response.data.text);
                } else {
                    $('#narStatus').text('Error loading article for TTS');
                }
            },
            error: function() {
                $('#narStatus').text('Error loading article for TTS');
            }
        });
    }

    function playBrowserTts(text) {
        if (!('speechSynthesis' in window)) {
            $('#narStatus').text('Text-to-Speech not supported in this browser');
            return;
        }

        // Cancel any ongoing speech
        speechSynthesis.cancel();

        currentUtterance = new SpeechSynthesisUtterance(text);
        const voices = speechSynthesis.getVoices();
        const langCode = languageMap[selectedLanguage] || 'en-NG';
        const voice = voices.find(v => v.lang === langCode) ||
                      voices.find(v => v.lang.startsWith(langCode.split('-')[0])) ||
                      voices.find(v => v.lang === 'en-US') ||
                      voices.find(v => v.lang === 'en-GB');

        if (voice) {
            currentUtterance.voice = voice;
        } else {
            $('#narStatus').text('No suitable voice found, using default');
        }

        currentUtterance.lang = langCode;
        currentUtterance.rate = 1.0;
        currentUtterance.pitch = 1.0;

        currentUtterance.onstart = function() {
            $('#narStatus').text('Playing via browser TTS');
            isPlaying = true;
            $('#narPlayBtn .nar-play-icon').text('⏸️');
            $('#narPlayBtn').contents().filter(function() {
                return this.nodeType === 3;
            }).first().replaceWith(' Pause');
            updateProgressBarTts();
        };

        currentUtterance.onend = function() {
            stopPlayback();
        };

        currentUtterance.onerror = function(event) {
            $('#narStatus').text('Error in TTS playback: ' + event.error);
            stopPlayback();
        };

        speechSynthesis.speak(currentUtterance);
    }

    function pausePlayback() {
        if (isPlaying && currentUtterance) {
            speechSynthesis.pause();
            $('#narStatus').text('Paused');
            isPlaying = false;
            $('#narPlayBtn .nar-play-icon').text('▶️');
            $('#narPlayBtn').contents().filter(function() {
                return this.nodeType === 3;
            }).first().replaceWith(' Play');
        }
    }

    function stopPlayback() {
        if (currentUtterance) {
            speechSynthesis.cancel();
            currentUtterance = null;
        }
        isPlaying = false;
        $('#narStatus').text('Stopped');
        $('#narPlayBtn .nar-play-icon').text('▶️');
        $('#narPlayBtn').contents().filter(function() {
            return this.nodeType === 3;
        }).first().replaceWith(' Play');
        $('.nar-progress-bar').css('width', '0%');
    }

    function updateProgressBar(audio) {
        if (!audio) return;
        const update = () => {
            if (audio.ended || audio.paused) return;
            const progress = (audio.currentTime / audio.duration) * 100;
            $('.nar-progress-bar').css('width', `${progress}%`);
            requestAnimationFrame(update);
        };
        requestAnimationFrame(update);
    }

    function updateProgressBarTts() {
        // Note: Browser TTS doesn't provide precise progress timing
        // Simulate progress for visual feedback
        let progress = 0;
        const interval = setInterval(() => {
            if (!isPlaying) {
                clearInterval(interval);
                return;
            }
            progress += 1; // Adjust increment for desired speed
            if (progress <= 100) {
                $('.nar-progress-bar').css('width', `${progress}%`);
            } else {
                clearInterval(interval);
            }
        }, 1000); // Adjust interval for smoother or faster updates
    }
});
