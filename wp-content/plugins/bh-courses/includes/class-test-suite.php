<?php
if (!defined('ABSPATH')) exit;

/**
 * Test Runner version of tests/QuizScoringTest.php and tests/StepsSanitizationTest.php,
 * runnable from Debug Tools without PHPUnit. Registration is skipped without OUS_TestRunner.
 */
class BHC_TestSuite {
    public static function init(): void {
        add_filter('bhcore_test_suites', [self::class, 'register']);
    }

    /**
     * @param array<string, mixed> $suites
     * @return array<string, mixed>
     */
    public static function register($suites): array {
        $suites['bh-courses'] = ['label' => 'BH Courses', 'callback' => [self::class, 'run']];
        return $suites;
    }

    /**
     * @param array<int, string> $choices
     * @return array<string, mixed>
     */
    private static function q(int $correct_index, $choices = ['A', 'B', 'C']): array {
        return ['question' => 'Q', 'choices' => $choices, 'correct_index' => $correct_index];
    }

    /** @return array<int, array<string, mixed>> */
    public static function run(): array {
        if (!class_exists('OUS_TestRunner')) return [];
        $rows = [];

        /* ---------- score_quiz() ---------- */

        $step = ['passing_score' => 70, 'questions' => [self::q(0), self::q(1)]];
        $r = BHC_Steps::score_quiz($step, [0 => 0, 1 => 1]);
        $rows[] = OUS_TestRunner::assert_same(100, $r['score'], 'All correct scores 100');
        $rows[] = OUS_TestRunner::assert_true($r['passed'], 'All correct passes');

        $r = BHC_Steps::score_quiz($step, [0 => 2, 1 => 2]);
        $rows[] = OUS_TestRunner::assert_same(0, $r['score'], 'All wrong scores 0');
        $rows[] = OUS_TestRunner::assert_false($r['passed'], 'All wrong fails');

        $step3 = ['passing_score' => 70, 'questions' => [self::q(0), self::q(0), self::q(0)]];
        $r = BHC_Steps::score_quiz($step3, [0 => 0, 1 => 9, 2 => 9]);
        $rows[] = OUS_TestRunner::assert_same(33, $r['score'], '1 of 3 correct rounds to 33% (not 33.33 truncated oddly, not 34)');

        $step2_50 = ['passing_score' => 50, 'questions' => [self::q(0), self::q(0)]];
        $r = BHC_Steps::score_quiz($step2_50, [0 => 0, 1 => 9]);
        $rows[] = OUS_TestRunner::assert_true($r['passed'], 'Score exactly at passing threshold (50%) passes, not fails');

        $r = BHC_Steps::score_quiz($step, [0 => 0]);
        $rows[] = OUS_TestRunner::assert_same(2, $r['total'], 'Unanswered question still counts toward the total');
        $rows[] = OUS_TestRunner::assert_same(50, $r['score'], 'Missing answer counts as incorrect, not excluded');

        $r = BHC_Steps::score_quiz(['passing_score' => 70, 'questions' => []], []);
        $rows[] = OUS_TestRunner::assert_same(0, $r['total'], 'Zero-question quiz does not divide by zero');
        $rows[] = OUS_TestRunner::assert_false($r['passed'], 'Zero-question quiz never auto-passes');

        $r = BHC_Steps::score_quiz(['questions' => [self::q(0), self::q(0), self::q(0)]], [0 => 0, 1 => 0, 2 => 9]);
        $rows[] = OUS_TestRunner::assert_false($r['passed'], 'Missing passing_score defaults to 70, not 0');

        /* ---------- save() sanitization ---------- */

        $rows[] = OUS_TestRunner::assert_same([], BHC_Steps::save(1, [['type' => 'not_a_real_type', 'content' => 'hi']]), 'Unknown step type is dropped entirely');

        // Rebuilding a lesson's content keeps which Bunny video it plays.
        $rebuilt = BH_Content::validate([['type' => 'bhc/video', 'attrs' => ['source' => 'bunny_stream', 'bunny_guid' => 'abc-123'], 'children' => []]]);
        $rows[] = OUS_TestRunner::assert_same('abc-123', $rebuilt[0]['attrs']['bunny_guid'] ?? null, 'Rebuilding a lesson keeps its Bunny video id');
        // Copy settings: lesson text only, never video ids or files.
        $lesson = "<!-- wp:bhc/video {\"source\":\"bunny_stream\",\"bunny_guid\":\"abc-123\",\"caption\":\"Old caption\"} /-->\n\n<!-- wp:bhc/resource {\"attachment_id\":42,\"label\":\"Old name\"} /-->";
        $text = BHC_Text_Transfer::lesson_text($lesson);
        $rows[] = OUS_TestRunner::assert_same($lesson, BHC_Text_Transfer::overlay($lesson, $text), 'Text copy: the same text leaves the lesson exactly as it was');
        $text[0]['text']['caption'] = 'New caption';
        $text[1]['text']['label'] = 'New name';
        $text[1]['text']['attachment_id'] = 999; // not a text field: must be ignored
        $copied = parse_blocks((string) BHC_Text_Transfer::overlay($lesson, $text));
        $rows[] = OUS_TestRunner::assert_same(['New caption', 'abc-123'], [$copied[0]['attrs']['caption'] ?? null, $copied[0]['attrs']['bunny_guid'] ?? null], 'Text copy: a new caption comes across and the video id stays');
        $rows[] = OUS_TestRunner::assert_same(['New name', 42], [$copied[2]['attrs']['label'] ?? null, $copied[2]['attrs']['attachment_id'] ?? null], 'Text copy: a new download name comes across and the file stays');
        $rows[] = OUS_TestRunner::assert_same(null, BHC_Text_Transfer::overlay($lesson, [$text[0]]), 'Text copy: a lesson whose steps differ is skipped, not guessed');
        $rows[] = OUS_TestRunner::assert_same([], BHC_Steps::save(1, [['content' => 'no type key']]), 'Step with no type key at all is dropped');

        $result = BHC_Steps::save(1, [['type' => 'text', 'content' => '<p>Safe</p><script>alert(1)</script>']]);
        $rows[] = OUS_TestRunner::assert_false(strpos($result[0]['content'] ?? '', '<script>') !== false, 'Text step strips <script> tags');

        $result = BHC_Steps::save(1, [['type' => 'image', 'attachment_ids' => [5, 0, '7', 'not-a-number'], 'caption' => '']]);
        $rows[] = OUS_TestRunner::assert_same([5, 7], array_values($result[0]['attachment_ids'] ?? []), 'Image step filters out zero/invalid attachment IDs');

        $rows[] = OUS_TestRunner::assert_same([], BHC_Steps::save(1, [['type' => 'video', 'source' => 'url', 'video_url' => '']]), 'Video URL step with empty URL is dropped');
        $rows[] = OUS_TestRunner::assert_same([], BHC_Steps::save(1, [['type' => 'video', 'source' => 'url', 'video_url' => 'not a url']]), 'Video URL step with invalid URL is dropped');

        /* ---------- video annotations ---------- */

        $video_step = ['type' => 'video', 'source' => 'upload', 'attachment_id' => 5, 'annotations' => [
            ['time' => 30, 'type' => 'note', 'payload' => ['text' => 'Watch the meter here']],
            ['time' => 5, 'type' => 'question', 'payload' => ['question' => 'What is this?', 'choices' => ['A', 'B'], 'correct_index' => 1]],
            ['time' => 10, 'type' => 'bogus_type', 'payload' => ['text' => 'dropped']],
            ['time' => 15, 'type' => 'note', 'payload' => ['text' => '']],
            ['time' => 20, 'type' => 'question', 'payload' => ['question' => 'No choices', 'choices' => [], 'correct_index' => 0]],
        ]];
        $result = BHC_Steps::save(1, [$video_step]);
        $annotations = $result[0]['annotations'] ?? [];
        $rows[] = OUS_TestRunner::assert_same(2, count($annotations), 'Video annotations: unknown type, empty text, and choiceless question are all dropped, leaving only the 2 valid ones');
        $rows[] = OUS_TestRunner::assert_same([5, 30], array_column($annotations, 'time'), 'Video annotations: sorted by time ascending regardless of authoring order');
        $rows[] = OUS_TestRunner::assert_same('question', $annotations[0]['type'] ?? null, 'Video annotations: the earlier (time=5) annotation is the question');

        $result = BHC_Steps::save(1, [['type' => 'video', 'source' => 'upload', 'attachment_id' => 5, 'annotations' => [
            ['time' => 1, 'type' => 'question', 'payload' => ['question' => 'Q', 'choices' => ['A', 'B'], 'correct_index' => 99]],
        ]]]);
        $rows[] = OUS_TestRunner::assert_same(1, $result[0]['annotations'][0]['payload']['correct_index'] ?? null, 'Video annotation question: out-of-range correct_index clamps to the last valid choice, same rule as a real quiz step');

        $rows[] = OUS_TestRunner::assert_same([], BHC_Steps::save(1, [['type' => 'video', 'source' => 'upload', 'attachment_id' => 5]])[0]['annotations'] ?? [], 'Video step with no annotations key at all defaults to an empty array, not an error');

        $result = BHC_Steps::save(1, [['type' => 'video', 'source' => 'upload', 'attachment_id' => 5, 'annotations' => [
            ['time' => 8, 'type' => 'banner', 'payload' => ['text' => 'Fun fact!']],
        ]]]);
        $rows[] = OUS_TestRunner::assert_same('Fun fact!', $result[0]['annotations'][0]['payload']['text'] ?? null, 'Video annotation: banner type (TRL-style, non-blocking) sanitizes as plain text, same as note/hotspot');
        $rows[] = OUS_TestRunner::assert_same(['duration' => 8, 'size' => 'medium'], array_intersect_key($result[0]['annotations'][0]['payload'] ?? [], ['duration' => 1, 'size' => 1]), 'Video banner without duration/size gets the 8s medium default');

        $result = BHC_Steps::save(1, [['type' => 'video', 'source' => 'upload', 'attachment_id' => 5, 'annotations' => [
            ['time' => 8, 'type' => 'banner', 'payload' => ['text' => 'x', 'duration' => 999, 'size' => '<script>']],
        ]]]);
        $rows[] = OUS_TestRunner::assert_same(['duration' => 30, 'size' => 'medium'], array_intersect_key($result[0]['annotations'][0]['payload'] ?? [], ['duration' => 1, 'size' => 1]), 'Video banner duration clamps to 30s and an unknown size falls back to medium');
        $banner_spots = BHC_Steps::save(1, [['type' => 'video', 'source' => 'upload', 'attachment_id' => 5, 'annotations' => [
            ['time' => 1, 'type' => 'banner', 'payload' => ['text' => 'old']],
            ['time' => 2, 'type' => 'banner', 'payload' => ['text' => 'new', 'place' => 'top-right', 'width' => 45]],
            ['time' => 3, 'type' => 'banner', 'payload' => ['text' => 'bad', 'place' => 'outside', 'width' => 5]],
        ]]])[0]['annotations'] ?? [];
        $rows[] = OUS_TestRunner::assert_same([['bottom-center', 100], ['top-right', 45], ['bottom-center', 20]], array_map(fn($a) => [$a['payload']['place'], $a['payload']['width']], $banner_spots),
            'Video banner placement: older banners stay full width at the bottom, a chosen spot is kept, nonsense falls back');

        $uid = OUS_Debug::get_or_create_test_user('bhc_resume_suite', false);
        delete_user_meta($uid, BHC_Progress::VIDEO_POSITIONS_META);
        BHC_Progress::save_video_position($uid, 999001, 2, 125);
        $rows[] = OUS_TestRunner::assert_same(125, BHC_Progress::video_position($uid, 999001, 2), 'Resume: a saved video position reads back for the same lesson + step');
        $rows[] = OUS_TestRunner::assert_same(0, BHC_Progress::video_position($uid, 999001, 3), 'Resume: another step of the same lesson has no position');
        BHC_Progress::save_video_position($uid, 999001, 2, 0);
        $rows[] = OUS_TestRunner::assert_same(0, BHC_Progress::video_position($uid, 999001, 2), 'Resume: saving 0 (video finished) clears the position');
        for ($i = 0; $i < BHC_Progress::VIDEO_POSITIONS_KEEP + 5; $i++) BHC_Progress::save_video_position($uid, 999100 + $i, 0, 10);
        $rows[] = OUS_TestRunner::assert_same(BHC_Progress::VIDEO_POSITIONS_KEEP, count((array) get_user_meta($uid, BHC_Progress::VIDEO_POSITIONS_META, true)), 'Resume: the per-user position map is capped, oldest dropped first');
        delete_user_meta($uid, BHC_Progress::VIDEO_POSITIONS_META);

        // Access: a course sold by price only must not open for any logged-in account.
        if (class_exists('BHM_Gate') && class_exists('BHM_Entitlements') && BHC_Gate::purchase_feature_enabled()) {
            $paid = (int) wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'publish', 'post_title' => 'Paid access test', 'meta_input' => ['bhcore_is_test' => 'bhc_paid_access', '_bhc_purchase_price_cents' => 4900]]);
            $rows[] = OUS_TestRunner::assert_true(!BHC_Gate::user_can_access_course($uid, $paid), 'Access: a price-only course is locked for a logged-in user who has not bought it');
            BHM_Entitlements::debug_grant_purchase($uid, $paid, 'course');
            $rows[] = OUS_TestRunner::assert_true(BHC_Gate::user_can_access_course($uid, $paid), 'Access: buying (or being gifted) the course opens it');
            global $wpdb;
            $wpdb->delete(BHM_Tables::entitlements(), ['user_id' => $uid, 'object_id' => $paid]);
            wp_delete_post($paid, true);
        }

        // Price: typed prices read the same everywhere, and one price drives the store product.
        $rows[] = OUS_TestRunner::assert_same([4900, 4950, 0, 0], [BHC_Gate::price_to_cents('$49'), BHC_Gate::price_to_cents('49.50'), BHC_Gate::price_to_cents(''), BHC_Gate::price_to_cents('free')], 'Price: "$49" and "49.50" read as dollars; empty or words mean not sold');
        $link = BHC_Gate::buy_link(123, 'cart');
        $rows[] = OUS_TestRunner::assert_true(str_contains($link, 'bhc_buy=123') && str_contains($link, 'bhc_to=cart') && !str_contains($link, 'add-to-cart'), 'Buy link: uses its own address (not WooCommerce\'s add-to-cart, which re-adds on refresh)');
        if (class_exists('BHM_ProductSync') && class_exists('BH_Commerce') && BH_Commerce::available() && BHC_Gate::purchase_feature_enabled()) {
            $pp = (int) wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'publish', 'post_title' => 'Price parity test', 'meta_input' => ['bhcore_is_test' => 'bhc_price_parity']]);
            BHC_Gate::set_purchase_price($pp, 5900);
            $pid = (int) get_post_meta($pp, '_bhm_purchase_wc_product_id', true);
            $product = $pid ? wc_get_product($pid) : null;
            $rows[] = OUS_TestRunner::assert_same([5900, 59.0], [(int) get_post_meta($pp, '_bhc_purchase_price_cents', true), $product ? (float) $product->get_regular_price() : null], 'Price: setting it (course screen or Customize) updates the course and its store product together');
            BHC_Gate::set_purchase_price($pp, 4900);
            $product = $pid ? wc_get_product($pid) : null;
            $rows[] = OUS_TestRunner::assert_same(49.0, $product ? (float) $product->get_regular_price() : null, 'Price: changing it again moves the store product with it');
            if ($pid) wp_delete_post($pid, true);
            wp_delete_post($pp, true);

            // Updating from 0.34 or older: a price typed in the Sales Page box carries over once.
            $tp = (int) wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'publish', 'post_title' => 'Typed price test', 'meta_input' => ['bhcore_is_test' => 'bhc_price_parity', '_bhc_purchase_price_cents' => 0]]);
            $keep = get_option(BHC_Sales_Page::OPTION, []);
            // WHY: the step runs once per site; leaving it marked done would skip the real courses.
            $adopted = get_option('bhc_sales_prices_adopted', null);
            update_option(BHC_Sales_Page::OPTION, ['courses' => [$tp => ['purchase_price' => '$100.00']]]);
            BHC_Sales_Page::adopt_typed_prices(true);
            $rows[] = OUS_TestRunner::assert_same(10000, BHC_Gate::purchase_price_cents($tp), 'Price: a Sales Page price typed before 0.35 ("$100.00") becomes the course price when it has none');
            BHC_Gate::set_purchase_price($tp, 4900);
            BHC_Sales_Page::adopt_typed_prices(true);
            $rows[] = OUS_TestRunner::assert_same(4900, BHC_Gate::purchase_price_cents($tp), 'Price: a course that has its own price keeps it');
            update_option(BHC_Sales_Page::OPTION, $keep);
            if ($adopted === null) delete_option('bhc_sales_prices_adopted');
            else update_option('bhc_sales_prices_adopted', $adopted, false);
            $tpid = (int) get_post_meta($tp, '_bhm_purchase_wc_product_id', true);
            if ($tpid) wp_delete_post($tpid, true);
            wp_delete_post($tp, true);
        }

        // Progress after Billy edits a lesson: completions for steps that no longer exist don't count.
        $pc = (int) wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'publish', 'post_title' => 'Percent test', 'meta_input' => ['bhcore_is_test' => 'bhc_percent']]);
        $pl = (int) wp_insert_post(['post_type' => 'bh_lesson', 'post_status' => 'publish', 'post_title' => 'Percent test lesson', 'meta_input' => ['bhcore_is_test' => 'bhc_percent', '_bhc_course_id' => $pc]]);
        update_post_meta($pc, '_bhc_lesson_order', [$pl]);
        BHC_Steps::save($pl, [['type' => 'text', 'content' => '<p>a</p>'], ['type' => 'text', 'content' => '<p>b</p>'], ['type' => 'text', 'content' => '<p>c</p>']]);
        foreach ([0, 1, 2] as $i) BHC_Progress::mark_step_complete($uid, $pl, $i);
        BHC_Steps::save($pl, [['type' => 'text', 'content' => '<p>only step now</p>']]);
        $rows[] = OUS_TestRunner::assert_same(100, BHC_Progress::course_percent($uid, $pc), 'Progress: a lesson trimmed from 3 steps to 1 reads 100%, never 300%');
        BHC_Steps::save($pl, [['type' => 'text', 'content' => '<p>a</p>'], ['type' => 'text', 'content' => '<p>b</p>']]);
        global $wpdb;
        $wpdb->delete(BHC_Tables::progress(), ['user_id' => $uid, 'lesson_id' => $pl]);
        BHC_Progress::mark_step_complete($uid, $pl, 0);
        $rows[] = OUS_TestRunner::assert_same(50, BHC_Progress::course_percent($uid, $pc), 'Progress: adding a step to a finished lesson shows what is left');
        BHC_Progress::save_video_position($uid, $pl, 0, 60);
        $rows[] = OUS_TestRunner::assert_same($pl, BHC_Progress::last_watched_lesson($uid, $pc), 'Continue: goes to the unfinished lesson whose video was last watched');
        BHC_Progress::mark_step_complete($uid, $pl, 1);
        $rows[] = OUS_TestRunner::assert_same(null, BHC_Progress::resume_lesson($uid, $pc), 'Continue: rewatching part of a finished lesson does not bring it back (a finished course says Review)');
        BHC_Progress::save_video_position($uid, $pl, 0, 0);
        $wpdb->delete(BHC_Tables::progress(), ['user_id' => $uid, 'lesson_id' => $pl]);
        wp_delete_post($pl, true);
        wp_delete_post($pc, true);

        // Private notes.
        BHC_Notes::erase_all($uid);
        $note = BHC_Notes::add($uid, 999001, 1, 83, "Bookmark <b>me</b>");
        $rows[] = OUS_TestRunner::assert_same(['step' => 1, 't' => 83, 'body' => 'Bookmark me'], is_array($note) ? array_intersect_key($note, ['step' => 1, 't' => 1, 'body' => 1]) : null, 'Notes: a bookmarked note keeps its step and time, with tags stripped from the text');
        $plain = BHC_Notes::add($uid, 999001, -1, 40, 'Plain');
        $rows[] = OUS_TestRunner::assert_same(-1, is_array($plain) ? $plain['t'] : null, 'Notes: a note without a video step stores no time');
        $rows[] = OUS_TestRunner::assert_true(is_wp_error(BHC_Notes::add($uid, 999001, -1, -1, '   ')), 'Notes: an empty note is refused');
        $rows[] = OUS_TestRunner::assert_true(is_array($note) && BHC_Notes::delete($uid, 999001, $note['id']) && count(BHC_Notes::get($uid, 999001)) === 1, 'Notes: delete removes only that note');
        $rows[] = OUS_TestRunner::assert_true(!BHC_Notes::delete($uid + 1, 999001, is_array($plain) ? $plain['id'] : ''), 'Notes: another user cannot delete them');
        BHC_Notes::erase_all($uid);
        $rows[] = OUS_TestRunner::assert_same([], BHC_Notes::get($uid, 999001), 'Notes: erase_all() (the privacy eraser) clears every note');

        $result = BHC_Steps::save(1, [['type' => 'quiz', 'questions' => [['question' => 'Q', 'choices' => ['A', 'B', 'C'], 'correct_index' => 99]]]]);
        $rows[] = OUS_TestRunner::assert_same(2, $result[0]['questions'][0]['correct_index'] ?? null, 'Out-of-range correct_index clamps to last valid choice');

        $result = BHC_Steps::save(1, [['type' => 'quiz', 'questions' => [['question' => 'Q', 'choices' => ['A', 'B'], 'correct_index' => -5]]]]);
        $rows[] = OUS_TestRunner::assert_same(0, $result[0]['questions'][0]['correct_index'] ?? null, 'Negative correct_index clamps to zero');

        $questions = [['question' => 'Q', 'choices' => ['A', 'B'], 'correct_index' => 0]];
        $too_high = BHC_Steps::save(1, [['type' => 'quiz', 'passing_score' => 500, 'questions' => $questions]]);
        $too_low = BHC_Steps::save(1, [['type' => 'quiz', 'passing_score' => -20, 'questions' => $questions]]);
        $rows[] = OUS_TestRunner::assert_same(100, $too_high[0]['passing_score'] ?? null, 'passing_score clamps to 100 max');
        $rows[] = OUS_TestRunner::assert_same(0, $too_low[0]['passing_score'] ?? null, 'passing_score clamps to 0 min');

        $rows[] = OUS_TestRunner::assert_same([], BHC_Steps::save(1, [['type' => 'quiz', 'passing_score' => 70, 'questions' => []]]), 'Quiz with zero questions is dropped entirely');

        $result = BHC_Steps::save(1, [['type' => 'quiz', 'max_attempts' => -3, 'questions' => $questions]]);
        $rows[] = OUS_TestRunner::assert_same(0, $result[0]['max_attempts'] ?? null, 'Negative max_attempts clamps to 0 (unlimited), never "zero attempts allowed"');

        $result = BHC_Steps::save(1, [
            ['type' => 'text', 'content' => 'first'],
            ['type' => 'image', 'attachment_ids' => [1]],
            ['type' => 'text', 'content' => 'third'],
        ]);
        $rows[] = OUS_TestRunner::assert_same(['text', 'image', 'text'], array_column($result, 'type'), 'Multistep lesson preserves authored order');

        /* ---------- quiz answer storage (BHC_Progress) ----------
         * Real tagged fake user + bhc_progress rows, cleaned up afterward. */
        if (class_exists('BHC_Progress') && class_exists('OUS_Debug')) {
            $rows = array_merge($rows, self::run_progress_tests());
            $rows = array_merge($rows, self::run_quiz_average_tests());
        }

        /* ---------- catalog search/sort (BHC_Render_Catalog::render_catalog()) ----------
         * Integration test against two tagged fixture courses; render_catalog()
         * reads $_GET and queries real posts, so there's no smaller seam. */
        if (class_exists('BHC_Render')) {
            $rows = array_merge($rows, self::run_catalog_tests());
        }

        /* ---------- gate/drip/progress-matrix interaction ----------
         * Both drip shapes, the "no enrollment = fails open" rule, and the batched
         * Student Progress queries. Real fixture course/lessons/enrollment, cleaned up. */
        if (class_exists('BHC_Gate') && class_exists('BHC_Progress') && class_exists('OUS_Debug')) {
            $rows = array_merge($rows, self::run_gate_drip_tests());
        }

        /* ---------- reviews (BHC_Reviews) ---------- */
        if (class_exists('BHC_Reviews') && class_exists('OUS_Debug')) {
            $rows = array_merge($rows, self::run_review_tests());
        }

        /* ---------- achievements (BHC_Achievements) ----------
         * Calls award()/count()/on_course_completed() directly to avoid unrelated
         * course_percent()/BH_Event/notification side effects. */
        if (class_exists('BHC_Achievements') && class_exists('OUS_Debug')) {
            $rows = array_merge($rows, self::run_achievement_tests());
        }

        /* ---------- leaderboard (BHC_Leaderboard) ----------
         * Competition-rank tie handling (1, 1, 3 — not 1, 1, 2). */
        if (class_exists('BHC_Leaderboard') && class_exists('OUS_Debug')) {
            $rows = array_merge($rows, self::run_leaderboard_tests());
        }

        /* ---------- is_course_completed() after course content changes ----------
         * A lesson added after completion must make the course incomplete again.
         * Needs real lesson posts, since course_percent() reads real _bhc_steps. */
        if (class_exists('OUS_Debug')) {
            $rows = array_merge($rows, self::run_completion_consistency_tests());
        }

        $rows = array_merge($rows, self::run_words_tests());
        if (class_exists('BHC_Site_Import') && class_exists('OUS_Site_Import_Ids')) $rows = array_merge($rows, self::run_site_import_tests());

        /* ---------- Lesson steps as students take them, and videos with no watch threshold ---------- */
        $lid = wp_insert_post(['post_type' => 'bh_lesson', 'post_status' => 'draft', 'post_title' => 'Steps test'], true);
        $uid = wp_insert_user(['user_login' => 'bhc_steps_test_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'bhc-steps-' . wp_rand() . '@example.invalid']);
        if (!is_wp_error($lid) && !is_wp_error($uid)) {
            update_post_meta($lid, '_bhc_steps', [
                ['type' => 'video', 'source' => 'bunny_stream'], ['type' => 'resource', 'attachment_id' => 1, 'label' => 'Notes'],
                ['type' => 'video', 'source' => 'bunny_stream', 'watch_threshold' => 50], ['type' => 'text'],
            ]);
            $steps = BHC_Steps::for_students($lid);
            $rows[] = OUS_TestRunner::assert_same(['video', 'video', 'text'], array_column($steps, 'type'), 'A Resource right after a video shows under it, not as a step of its own');
            $rows[] = OUS_TestRunner::assert_same(1, count($steps[0]['downloads'] ?? []), 'The folded Resource is kept as that video\'s download');
            $rows[] = OUS_TestRunner::assert_same(3, BHC_Steps::count($lid), 'Step count uses the students\' numbering');
            $rows[] = OUS_TestRunner::assert_same(false, BHC_Progress::update_watch_progress((int) $uid, (int) $lid, 0, 94), 'A video with no threshold is not done at 94%');
            $rows[] = OUS_TestRunner::assert_same(true, BHC_Progress::update_watch_progress((int) $uid, (int) $lid, 0, 95), 'A video with no threshold ticks itself off at 95%');
            $rows[] = OUS_TestRunner::assert_same(true, BHC_Progress::update_watch_progress((int) $uid, (int) $lid, 1, 50), 'A video with its own threshold still uses it');
            BHC_Progress::update_watch_progress((int) $uid, (int) $lid, 0, 40); // rewinding never lowers it
            $rows[] = OUS_TestRunner::assert_same(73, BHC_Progress::lesson_watched_percent((int) $uid, (int) $lid), 'Sidebar watch bar: furthest point per video, averaged (95 and 50)');
            global $wpdb;
            $wpdb->delete(BHC_Tables::progress(), ['user_id' => (int) $uid]);
        }
        if (!is_wp_error($lid)) wp_delete_post($lid, true);
        if (!is_wp_error($uid)) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user((int) $uid); }

        /* ---------- course feedback: the copy to the support inbox ---------- */
        if (class_exists('BHC_Feedback')) {
            $fid = OUS_Debug::get_or_create_test_user('bhc_feedback_suite', false);
            $fu = get_userdata($fid);
            $fc = (int) wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'draft', 'post_title' => 'Feedback test', 'meta_input' => ['bhcore_is_test' => 'bhc_feedback']]);
            $sent = [];
            // Caught here: a test never sends real mail.
            $catch = function ($short, $atts) use (&$sent) { $sent[] = $atts; return true; };
            add_filter('pre_wp_mail', $catch, 10, 2);
            BHC_Feedback::email_support($fid, $fc, "It's great\nThanks");
            remove_filter('pre_wp_mail', $catch, 10);
            $m = $sent[0] ?? ['to' => '', 'subject' => '', 'message' => '', 'headers' => []];
            $rows[] = OUS_TestRunner::assert_same([1, BHC_Words::get('admin.feedback.email_to'), true, true, true], [
                count($sent), $m['to'], strpos($m['subject'], 'Feedback test') !== false, strpos($m['message'], "It's great\nThanks") !== false,
                $fu && strpos(implode("\n", (array) $m['headers']), '<' . $fu->user_email . '>') !== false,
            ], 'Course feedback: one email to support with the message, and replies go to the student');
            wp_delete_post($fc, true);
        }

        /* ---------- Sales Page video: what Customize accepts ---------- */
        if (class_exists('BHC_Sales_Page')) {
            $vid = 'b55bedfa-c6f7-4df4-8dea-57c951ec7e39';
            $rows[] = OUS_TestRunner::assert_same([$vid, $vid, $vid, ''], [
                BHC_Sales_Page::bunny_id(' ' . strtoupper($vid) . ' '),
                BHC_Sales_Page::bunny_id('https://iframe.mediadelivery.net/play/123456/' . $vid),
                BHC_Sales_Page::bunny_id('<iframe src="https://iframe.mediadelivery.net/embed/123456/' . $vid . '?autoplay=true"></iframe>'),
                BHC_Sales_Page::bunny_id('my video'),
            ], 'Sales Page video: an ID, a Bunny link or its embed code all give the ID; anything else gives none');
            $rows[] = OUS_TestRunner::assert_same(['large', 'medium', 'standard'], [
                BHC_Sales_Page::clean_video_choice('trailer_size', 'large'), BHC_Sales_Page::clean_video_choice('trailer_size', 'huge'), BHC_Sales_Page::clean_video_choice('trailer_shape', ''),
            ], 'Sales Page video: size and shape fall back to medium and 4:3');
        }

        /* ---------- Copy settings between sites: Sales Page boxes travel by course address ---------- */
        if (class_exists('BHC_Sales_Page')) {
            $cid = wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'draft', 'post_title' => 'Transfer map test', 'post_name' => 'bhc-transfer-map-test'], true);
            if (!is_wp_error($cid)) {
                $out = BHC_Sales_Page::transfer_export_map(['courses' => [$cid => ['description' => 'Hi']]]);
                $rows[] = OUS_TestRunner::assert_same(['bhc-transfer-map-test'], array_keys($out['courses']), 'Sales Page export files a course box by the course address, not its number');
                [$back, $notes] = BHC_Sales_Page::transfer_import_map(['courses' => ['bhc-transfer-map-test' => ['description' => 'Hi'], 'no-such-course-here' => []]]);
                $rows[] = OUS_TestRunner::assert_same('Hi', $back['courses'][$cid]['description'] ?? null, 'Sales Page import puts the box back under this site\'s number for that course');
                $rows[] = OUS_TestRunner::assert_same(1, count($notes), 'A box for a course this site doesn\'t have is skipped with a note');
                [, $old] = BHC_Sales_Page::transfer_import_map(['courses' => ['1949' => []]]);
                $rows[] = OUS_TestRunner::assert_same([BHC_Words::get('admin.sales.transfer_old_file')], $old, 'A box filed by number (older files) is skipped and says to export again');
                wp_delete_post($cid, true);
            }
        }

        return $rows;
    }

    /**
     * Match a Local export: the files a course and its lessons point at are found, and their ids
     * become this site's (missing ones dropped, so live keeps its own).
     * @return array<int, array<string, mixed>>
     */
    private static function run_site_import_tests(): array {
        $rows = [];
        $steps = [
            ['type' => 'image', 'attachment_ids' => [11, 12], 'caption' => ''],
            ['type' => 'resource', 'attachment_id' => 13, 'label' => 'Chart'],
            ['type' => 'audio-compare', 'attachment_id_a' => 14, 'attachment_id_b' => 99],
            ['type' => 'video', 'source' => 'bunny_stream', 'bunny_guid' => 'abc'],
        ];
        $rows[] = OUS_TestRunner::assert_same([10, 11, 12, 13, 14, 99], BHC_Site_Import::lesson_files(['_thumbnail_id' => '10', '_bhc_steps' => $steps]), 'Local export: every file a lesson uses is brought (pictures, resources, audio, thumbnail)');
        $rows[] = OUS_TestRunner::assert_same([20, 21, 22], BHC_Site_Import::course_files(['_thumbnail_id' => '20', '_bhc_downloads' => [['attachment_id' => 21, 'label' => 'PDF', 'lesson_id' => 0], ['attachment_id' => 22, 'label' => 'Zip', 'lesson_id' => 5]]]), 'Local export: a course\'s picture and downloads (PDFs etc.) are brought');

        $ids = new OUS_Site_Import_Ids(['posts' => []], [10 => 110, 11 => 111, 13 => 113, 14 => 114, 21 => 121]);
        $lesson = BHC_Site_Import::map_lesson(['_thumbnail_id' => '10', '_bhc_steps' => $steps, '_bhc_module_title' => 'Part 1'], $ids);
        $rows[] = OUS_TestRunner::assert_same(
            ['110', [111], 113, 114, 0, 'abc', 'Part 1'],
            [$lesson['_thumbnail_id'], $lesson['_bhc_steps'][0]['attachment_ids'], $lesson['_bhc_steps'][1]['attachment_id'], $lesson['_bhc_steps'][2]['attachment_id_a'], $lesson['_bhc_steps'][2]['attachment_id_b'], $lesson['_bhc_steps'][3]['bunny_guid'], $lesson['_bhc_module_title']],
            'Local export: lesson step files point at this site\'s copies; videos and text are kept'
        );
        $course = BHC_Site_Import::map_course(['_bhc_page_id' => '7', '_thumbnail_id' => '55', '_bhc_lesson_order' => [1, 2], '_bhc_downloads' => [['attachment_id' => 21, 'label' => 'PDF', 'lesson_id' => 0], ['attachment_id' => 98, 'label' => 'Gone', 'lesson_id' => 0]], '_bhc_purchase_price_cents' => '4900'], $ids);
        $rows[] = OUS_TestRunner::assert_same(
            [false, false, [], [['attachment_id' => 121, 'label' => 'PDF', 'lesson_id' => 0]], '4900', false],
            [isset($course['_bhc_page_id']), isset($course['_thumbnail_id']), $course['_bhc_lesson_order'], $course['_bhc_downloads'], $course['_bhc_purchase_price_cents'], isset(BHC_Site_Import::map_course(['_bhc_purchase_price_cents' => '0'], $ids)['_bhc_purchase_price_cents'])],
            'Local export: a course\'s page and picture are left as live has them when not found; downloads without a file are dropped; a price of 0 never replaces live\'s price'
        );
        return $rows;
    }

    /**
     * Every wording key the code asks for exists in words.php, so a renamed or deleted
     * key is caught here instead of showing up as "lesson.next_lesson" on a student's screen.
     * @return array<int, array<string, mixed>>
     */
    private static function run_words_tests(): array {
        $words = BHC_Words::all();
        $used = [];
        $files = array_merge(glob(BHC_PATH . 'includes/*.php') ?: [], glob(BHC_PATH . 'assets/ts/*.ts') ?: []);
        foreach ($files as $file) {
            if (basename($file) === 'class-test-suite.php') continue;
            // Every quoted key inside a BHC_Words / bhcWord call, including ternary picks.
            preg_match_all('/(?:BHC_Words::(?:e|get|html)|bhcWord)\(([^;]*?)\)/', (string) file_get_contents($file), $calls);
            foreach ($calls[1] as $args) {
                // WHY: skip a quoted start that's joined to more ('sales.faq' . $i . '_q'); it isn't a whole key.
                preg_match_all("/'([a-z0-9_]+\.[a-z0-9_]+)'(?!\s*\.)/", $args, $m);
                $used = array_merge($used, $m[1]);
            }
        }
        $missing = array_values(array_diff(array_unique($used), array_keys($words)));
        return [
            OUS_TestRunner::assert_true(count($used) > 100, 'words.php: found the wording keys used in the code (' . count(array_unique($used)) . ')'),
            OUS_TestRunner::assert_same([], $missing, 'words.php has every key the code uses'),
            OUS_TestRunner::assert_same('Lesson 2 of 5', BHC_Words::get('lesson.position', ['n' => 2, 'total' => 5]), 'BHC_Words::get() fills in {placeholders}'),
            OUS_TestRunner::assert_same('no.such_key', BHC_Words::get('no.such_key'), 'A missing key shows the key itself, so it gets noticed'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function run_completion_consistency_tests(): array {
        $rows = [];
        $uid = OUS_Debug::get_or_create_test_user('bhc_completion_consistency_suite', false);

        $course_id = wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'publish', 'post_title' => 'BHC Test Suite Completion-Consistency Fixture'], true);
        $lesson_a = wp_insert_post(['post_type' => 'bhc_lesson', 'post_status' => 'publish', 'post_title' => 'Fixture Lesson A', 'meta_input' => ['_bhc_course_id' => $course_id]], true);
        if (is_wp_error($course_id) || is_wp_error($lesson_a)) {
            return [['name' => 'BHC_TestSuite completion-consistency fixture insert failed', 'pass' => false, 'message' => '']];
        }
        BHC_Steps::save($lesson_a, [['type' => 'text', 'content' => 'Step one']]);
        update_post_meta($course_id, '_bhc_lesson_order', [$lesson_a]);

        BHC_Progress::mark_step_complete($uid, $lesson_a, 0);
        $rows[] = OUS_TestRunner::assert_same(100, BHC_Progress::course_percent($uid, $course_id), 'course_percent(): 100 once the only lesson\'s only step is complete');
        $rows[] = OUS_TestRunner::assert_true(BHC_Progress::is_course_completed($uid, $course_id), 'is_course_completed(): true once course_percent() genuinely reads 100 and a completions row exists');

        // A lesson added after the student completed the course.
        $lesson_b = wp_insert_post(['post_type' => 'bhc_lesson', 'post_status' => 'publish', 'post_title' => 'Fixture Lesson B (added later)', 'meta_input' => ['_bhc_course_id' => $course_id]], true);
        BHC_Steps::save($lesson_b, [['type' => 'text', 'content' => 'Step one of the new lesson']]);
        update_post_meta($course_id, '_bhc_lesson_order', [$lesson_a, $lesson_b]);

        $rows[] = OUS_TestRunner::assert_same(50, BHC_Progress::course_percent($uid, $course_id), 'course_percent(): correctly recalculates against the CURRENT lesson set (drops to 50 once a second, unfinished lesson exists)');
        $rows[] = OUS_TestRunner::assert_false(BHC_Progress::is_course_completed($uid, $course_id), 'is_course_completed(): false now, even though a bhc_completions row still exists from before the new lesson was added — this is the exact bug the live walkthrough found');

        // Completing the new lesson too restores full completion.
        BHC_Progress::mark_step_complete($uid, $lesson_b, 0);
        $rows[] = OUS_TestRunner::assert_same(100, BHC_Progress::course_percent($uid, $course_id), 'course_percent(): back to 100 once the newly-added lesson is also completed');
        $rows[] = OUS_TestRunner::assert_true(BHC_Progress::is_course_completed($uid, $course_id), 'is_course_completed(): true again once the student has genuinely finished everything currently in the course');

        // Cleanup.
        global $wpdb;
        $wpdb->delete(BHC_Tables::progress(), ['user_id' => $uid, 'lesson_id' => $lesson_a]);
        $wpdb->delete(BHC_Tables::progress(), ['user_id' => $uid, 'lesson_id' => $lesson_b]);
        $wpdb->delete(BHC_Tables::completions(), ['user_id' => $uid, 'course_id' => $course_id]);
        wp_delete_post($lesson_a, true);
        wp_delete_post($lesson_b, true);
        wp_delete_post($course_id, true);

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private static function run_review_tests(): array {
        $rows = [];
        global $wpdb;

        $course_id = wp_insert_post([
            'post_type' => 'bh_course', 'post_status' => 'publish',
            'post_title' => 'Reviews Test Fixture Course', 'meta_input' => ['bhcore_is_test' => 'bhc_reviews_suite'],
        ], true);
        if (is_wp_error($course_id)) {
            return [['name' => 'Reviews test fixture creation failed', 'pass' => false, 'message' => 'Could not create fixture bh_course post — skipping review tests.']];
        }

        $uid = OUS_Debug::get_or_create_test_user('bhc_reviews_suite', false);
        $enroll_table = BHC_Tables::enrollments();
        $wpdb->delete($enroll_table, ['user_id' => $uid, 'course_id' => $course_id]);
        $reviews_table = BHC_Tables::reviews();
        $wpdb->delete($reviews_table, ['user_id' => $uid, 'course_id' => $course_id]);

        // Reviews are opt-in per course.
        BHC_Progress::enroll_if_needed($uid, $course_id);
        $result = BHC_Reviews::submit_review($uid, $course_id, 5, 'Reviews are off here');
        $rows[] = OUS_TestRunner::assert_same('bhc_review_disabled', is_wp_error($result) ? $result->get_error_code() : 'accepted', 'submit_review() refuses a course whose Reviews switch is off (the default)');
        $wpdb->delete($enroll_table, ['user_id' => $uid, 'course_id' => $course_id]);
        update_post_meta($course_id, '_bhc_reviews_enabled', 1);

        // Not enrolled yet: some real access is still required.
        $result = BHC_Reviews::submit_review($uid, $course_id, 5, 'Great course!');
        $rows[] = OUS_TestRunner::assert_true(is_wp_error($result), 'submit_review() rejects a user with no enrollment at all');

        // Enrolled but not completed: lands as 'pending' with completed_at_review = 0.
        $wpdb->insert($enroll_table, ['user_id' => $uid, 'course_id' => $course_id, 'enrolled_at' => current_time('mysql', true)]);
        $result = BHC_Reviews::submit_review($uid, $course_id, 5, 'Great course, still working through it.');
        $rows[] = OUS_TestRunner::assert_true($result === true, 'submit_review() succeeds for an enrolled (not yet completed) user');

        $mine = BHC_Reviews::user_review($uid, $course_id);
        $rows[] = OUS_TestRunner::assert_same('pending', $mine['status'] ?? null, 'A freshly submitted review starts as pending, never auto-approved');
        $rows[] = OUS_TestRunner::assert_same(0, (int) ($mine['completed_at_review'] ?? -1), 'completed_at_review is 0 for an enrolled-but-not-completed reviewer');

        // Rating out-of-range clamps rather than rejecting outright.
        BHC_Reviews::submit_review($uid, $course_id, 99, 'Rating way too high.');
        $clamped = BHC_Reviews::user_review($uid, $course_id);
        $rows[] = OUS_TestRunner::assert_same(5, (int) ($clamped['rating'] ?? 0), 'An out-of-range rating clamps to 5, not rejected or stored raw');

        // Not publicly counted until approved.
        $avg_before = BHC_Reviews::average_rating($course_id);
        $rows[] = OUS_TestRunner::assert_same(0, $avg_before['count'], 'A pending review does not count toward the public average rating');
        $visible = BHC_Reviews::reviews_for_course($course_id, 'approved');
        $rows[] = OUS_TestRunner::assert_same(0, count($visible), 'A pending review does not appear in the public (approved-only) review list');

        // Approved now counts; completed_at_review is a submission-time snapshot.
        $wpdb->update($reviews_table, ['status' => 'approved'], ['user_id' => $uid, 'course_id' => $course_id]);
        $avg_after = BHC_Reviews::average_rating($course_id);
        $rows[] = OUS_TestRunner::assert_same(1, $avg_after['count'], 'An approved review counts toward the public average rating');
        $rows[] = OUS_TestRunner::assert_same(5.0, $avg_after['average'], 'average_rating() reflects the single approved review\'s rating');

        // Resubmitting resets to pending and updates the same row (UNIQUE KEY user_course).
        BHC_Reviews::submit_review($uid, $course_id, 3, 'Revised opinion after finishing.');
        $after_edit = BHC_Reviews::user_review($uid, $course_id);
        $rows[] = OUS_TestRunner::assert_same('pending', $after_edit['status'] ?? null, 'Editing an approved review resets its status back to pending, not grandfathered in');
        $row_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $reviews_table WHERE user_id = %d AND course_id = %d", $uid, $course_id));
        $rows[] = OUS_TestRunner::assert_same(1, $row_count, 'Editing a review UPDATEs the existing row rather than inserting a second one');

        // Bulk average_ratings() must agree with average_rating().
        $wpdb->update($reviews_table, ['status' => 'approved'], ['user_id' => $uid, 'course_id' => $course_id]);
        $bulk = BHC_Reviews::average_ratings();
        $rows[] = OUS_TestRunner::assert_true(isset($bulk[$course_id]) && (float) $bulk[$course_id]['average'] === 3.0, 'average_ratings() bulk helper agrees with average_rating() for the same course');

        // Cleanup.
        $wpdb->delete($reviews_table, ['user_id' => $uid, 'course_id' => $course_id]);
        $wpdb->delete($enroll_table, ['user_id' => $uid, 'course_id' => $course_id]);
        wp_delete_post($course_id, true);

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private static function run_gate_drip_tests(): array {
        $rows = [];
        global $wpdb;

        $course_id = wp_insert_post([
            'post_type' => 'bh_course', 'post_status' => 'publish',
            'post_title' => 'Gate/Drip Test Fixture Course', 'meta_input' => ['bhcore_is_test' => 'bhc_gate_drip_suite'],
        ], true);
        if (is_wp_error($course_id)) {
            return [['name' => 'Gate/drip test fixture creation failed', 'pass' => false, 'message' => 'Could not create fixture bh_course post — skipping gate/drip tests.']];
        }

        $undripped_lesson = wp_insert_post([
            'post_type' => 'bh_lesson', 'post_status' => 'publish',
            'post_title' => 'Undripped Fixture Lesson', 'meta_input' => ['bhcore_is_test' => 'bhc_gate_drip_suite', '_bhc_course_id' => $course_id],
        ], true);
        $delay_lesson = wp_insert_post([
            'post_type' => 'bh_lesson', 'post_status' => 'publish',
            'post_title' => 'Delay Fixture Lesson', 'meta_input' => [
                'bhcore_is_test' => 'bhc_gate_drip_suite', '_bhc_course_id' => $course_id, '_bhc_available_after_days' => 7,
            ],
        ], true);
        $date_lesson = wp_insert_post([
            'post_type' => 'bh_lesson', 'post_status' => 'publish',
            'post_title' => 'Date Fixture Lesson', 'meta_input' => [
                'bhcore_is_test' => 'bhc_gate_drip_suite', '_bhc_course_id' => $course_id,
                '_bhc_available_on_date' => gmdate('Y-m-d', strtotime('+3 days')),
            ],
        ], true);

        if (is_wp_error($undripped_lesson) || is_wp_error($delay_lesson) || is_wp_error($date_lesson)) {
            wp_delete_post($course_id, true);
            return [['name' => 'Gate/drip test fixture creation failed', 'pass' => false, 'message' => 'Could not create fixture bh_lesson posts — skipping gate/drip tests.']];
        }

        update_post_meta($course_id, '_bhc_lesson_order', [$undripped_lesson, $delay_lesson, $date_lesson]);

        $uid = OUS_Debug::get_or_create_test_user('bhc_gate_drip_suite', false);

        // No enrollment yet: a relative-delay lesson fails open.
        $enroll_table = BHC_Tables::enrollments();
        $wpdb->delete($enroll_table, ['user_id' => $uid, 'course_id' => $course_id]);

        $rows[] = OUS_TestRunner::assert_true(BHC_Gate::lesson_is_open($uid, $undripped_lesson), 'A lesson with no drip rule at all is always open');
        $rows[] = OUS_TestRunner::assert_true(BHC_Gate::lesson_is_open($uid, $delay_lesson), 'A relative-delay lesson is open for a not-yet-enrolled user (fails open, does not permanently lock)');

        // Now enroll them "today" — a 7-day delay lesson must be closed.
        $wpdb->insert($enroll_table, ['user_id' => $uid, 'course_id' => $course_id, 'enrolled_at' => current_time('mysql', true)]);
        $rows[] = OUS_TestRunner::assert_false(BHC_Gate::lesson_is_open($uid, $delay_lesson), 'A 7-day-delay lesson is locked immediately after enrollment');

        // Backdate the enrollment past the delay window (an UPDATE on the same row).
        $wpdb->update($enroll_table, ['enrolled_at' => gmdate('Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS)], ['user_id' => $uid, 'course_id' => $course_id]);
        $rows[] = OUS_TestRunner::assert_true(BHC_Gate::lesson_is_open($uid, $delay_lesson), 'A 7-day-delay lesson opens once 8 days have passed since enrollment');

        // Fixed-date lesson: 3 days in the future must be closed; moving
        // the date to yesterday must open it.
        $rows[] = OUS_TestRunner::assert_false(BHC_Gate::lesson_is_open($uid, $date_lesson), 'A fixed-date lesson set 3 days in the future is closed');
        update_post_meta($date_lesson, '_bhc_available_on_date', gmdate('Y-m-d', strtotime('-1 day')));
        $rows[] = OUS_TestRunner::assert_true(BHC_Gate::lesson_is_open($uid, $date_lesson), 'A fixed-date lesson set to yesterday is open');

        // enrolled_user_ids() includes the fixture user and excludes a non-enrolled one.
        $enrolled_ids = BHC_Progress::enrolled_user_ids($course_id);
        $rows[] = OUS_TestRunner::assert_true(in_array((int) $uid, $enrolled_ids, true), 'enrolled_user_ids() includes a user with a real enrollment row');
        $rows[] = OUS_TestRunner::assert_false(in_array(999999999, $enrolled_ids, true), 'enrolled_user_ids() does not include an arbitrary non-enrolled user ID');

        // course_progress_matrix(): its three views must agree with a quiz-shaped write.
        BHC_Progress::mark_step_complete($uid, $undripped_lesson, 0, 80, true);
        $matrix = BHC_Progress::course_progress_matrix($course_id);
        $rows[] = OUS_TestRunner::assert_true(in_array((int) $uid, $matrix['user_ids'], true), 'course_progress_matrix() includes a user with a real progress row');
        $rows[] = OUS_TestRunner::assert_same([0], $matrix['completed'][$uid][$undripped_lesson] ?? null, 'course_progress_matrix() records the completed step index for the right user/lesson');
        $rows[] = OUS_TestRunner::assert_same([80.0], $matrix['quiz_scores'][$undripped_lesson][0] ?? null, 'course_progress_matrix() records the quiz score for the right lesson/step');
        $rows[] = OUS_TestRunner::assert_true(!empty($matrix['last_activity'][$uid]), 'course_progress_matrix() records a last-activity timestamp for the user');

        // Course not completed yet, so the user must not appear.
        $completed_ids = BHC_Progress::completed_user_ids($course_id, [$uid]);
        $rows[] = OUS_TestRunner::assert_false(isset($completed_ids[$uid]), 'completed_user_ids() does not mark a user complete who has not finished the course');

        // Cleanup: these are published posts that would otherwise show in the catalog.
        $progress_table = BHC_Tables::progress();
        $wpdb->delete($progress_table, ['user_id' => $uid, 'lesson_id' => $undripped_lesson]);
        $wpdb->delete($enroll_table, ['user_id' => $uid, 'course_id' => $course_id]);
        wp_delete_post($undripped_lesson, true);
        wp_delete_post($delay_lesson, true);
        wp_delete_post($date_lesson, true);
        wp_delete_post($course_id, true);

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private static function run_catalog_tests(): array {
        $rows = [];
        $saved_get = $_GET;

        $course_a = wp_insert_post([
            'post_type' => 'bh_course', 'post_status' => 'publish',
            'post_title' => 'Zebra Mixing Fundamentals', 'meta_input' => ['bhcore_is_test' => 'bhc_catalog_suite'],
        ], true);
        $course_b = wp_insert_post([
            'post_type' => 'bh_course', 'post_status' => 'publish',
            'post_title' => 'Aardvark Mastering Basics', 'meta_input' => ['bhcore_is_test' => 'bhc_catalog_suite'],
        ], true);

        if (is_wp_error($course_a) || is_wp_error($course_b)) {
            return [['name' => 'Catalog test fixture creation failed', 'pass' => false, 'message' => 'Could not create fixture bh_course posts — skipping catalog tests.']];
        }

        // Title sort must beat insertion/ID order (Zebra was inserted first).
        $_GET = ['bhc_sort' => 'alpha'];
        $html = BHC_Render_Catalog::render_catalog();
        $pos_a = strpos($html, 'Aardvark Mastering Basics');
        $pos_z = strpos($html, 'Zebra Mixing Fundamentals');
        $rows[] = OUS_TestRunner::assert_true(
            $pos_a !== false && $pos_z !== false && $pos_a < $pos_z,
            'sort=alpha renders "Aardvark..." before "Zebra..." (real A-Z title order, not creation/ID order)'
        );

        // A keyword matching only one fixture excludes the other.
        $_GET = ['bhc_s' => 'Zebra'];
        $html_search = BHC_Render_Catalog::render_catalog();
        $rows[] = OUS_TestRunner::assert_true(strpos($html_search, 'Zebra Mixing Fundamentals') !== false, 'search "Zebra" includes the matching course');
        $rows[] = OUS_TestRunner::assert_false(strpos($html_search, 'Aardvark Mastering Basics') !== false, 'search "Zebra" excludes the non-matching course');

        // No matches renders the shared BHY_Style::empty_state_html() component.
        $_GET = ['bhc_s' => 'ThisStringMatchesNoFixtureCourseTitleAtAll12345'];
        $html_empty = BHC_Render_Catalog::render_catalog();
        $has_empty_state = strpos($html_empty, 'bhy-empty-state') !== false || strpos($html_empty, 'bhc-empty') !== false;
        $rows[] = OUS_TestRunner::assert_true($has_empty_state, 'a search matching nothing renders the empty-state message, not a fatal or the full unfiltered list');

        $_GET = $saved_get;

        // Cleanup: real published posts.
        wp_delete_post($course_a, true);
        wp_delete_post($course_b, true);

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private static function run_progress_tests(): array {
        $rows = [];
        global $wpdb;
        $uid = OUS_Debug::get_or_create_test_user('bhc_progress_suite', false);
        $lesson_id = 999999001; // a fake lesson ID — bhc_progress has no FK constraint to bh_lesson, so this is safe and avoids needing a real post fixture
        $table = BHC_Tables::progress();

        // Clean slate for this fake user/lesson pair before asserting anything.
        $wpdb->delete($table, ['user_id' => $uid, 'lesson_id' => $lesson_id]);

        $answers_payload = wp_json_encode([
            'score' => 100, 'passed' => true, 'passing_score' => 70,
            'questions' => [['q' => 'Q1', 'choices' => ['A', 'B'], 'correct_index' => 0, 'chosen_index' => 0]],
        ]);
        BHC_Progress::mark_step_complete($uid, $lesson_id, 0, 100, true, $answers_payload);

        $row_exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_id = %d AND lesson_id = %d AND step_index = %d", $uid, $lesson_id, 0
        ));
        $rows[] = OUS_TestRunner::assert_same(1, $row_exists, 'mark_step_complete() with an answers payload writes exactly one progress row');

        $stored = BHC_Progress::stored_answers($uid, $lesson_id, 0);
        $rows[] = OUS_TestRunner::assert_true(is_array($stored) && !empty($stored['questions']), 'stored_answers() decodes the JSON snapshot back into a real array with a questions key');
        $rows[] = OUS_TestRunner::assert_same(0, $stored['questions'][0]['chosen_index'] ?? null, 'stored_answers() round-trip preserves the exact chosen_index recorded at submission time');
        $rows[] = OUS_TestRunner::assert_same(100, $stored['score'] ?? null, 'stored_answers() round-trip preserves the score');

        // A plain step must store real SQL NULLs, and stored_answers() returns null.
        BHC_Progress::mark_step_complete($uid, $lesson_id, 1, null, null, null);
        $plain_passed = $wpdb->get_var($wpdb->prepare(
            "SELECT passed FROM $table WHERE user_id = %d AND lesson_id = %d AND step_index = %d", $uid, $lesson_id, 1
        ));
        $rows[] = OUS_TestRunner::assert_same(null, $plain_passed, 'A plain (non-quiz) step writes a real SQL NULL for passed, not 0');
        $rows[] = OUS_TestRunner::assert_same(null, BHC_Progress::stored_answers($uid, $lesson_id, 1), 'stored_answers() on a plain step with no answers column returns null, not an error');

        // A retry updates in place (latest-attempt-only), not a second row.
        BHC_Progress::mark_step_complete($uid, $lesson_id, 0, 50, false, wp_json_encode(['score' => 50, 'passed' => false, 'questions' => []]));
        $row_count_after_retry = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_id = %d AND lesson_id = %d AND step_index = %d", $uid, $lesson_id, 0
        ));
        $rows[] = OUS_TestRunner::assert_same(1, $row_count_after_retry, 'a second attempt at the same step updates the existing row rather than inserting a second one');
        $latest = BHC_Progress::stored_answers($uid, $lesson_id, 0);
        $rows[] = OUS_TestRunner::assert_same(50, $latest['score'] ?? null, 'after a retry, stored_answers() reflects the LATEST attempt, not the first');

        // Cleanup.
        $wpdb->delete($table, ['user_id' => $uid, 'lesson_id' => $lesson_id]);

        $positions = ['11:0' => 40, '99:0' => 10, '12:1' => 75, '11:2' => 5];
        $rows[] = OUS_TestRunner::assert_same([11, 12], BHC_Progress::lessons_by_recent_watch($positions, [10, 11, 12]), 'Continue: lessons this course has a saved video spot in, most recently watched first; other courses ignored');
        $rows[] = OUS_TestRunner::assert_same([], BHC_Progress::lessons_by_recent_watch([], [10, 11]), 'Continue: nothing watched yet means no lesson to go back to (the button says Start)');

        return $rows;
    }

    // course_quiz_average() reads lesson IDs from a real course's _bhc_lesson_order,
    // so a real fixture course points at the fake lesson IDs.
    /** @return array<int, array<string, mixed>> */
    private static function run_quiz_average_tests(): array {
        $rows = [];
        global $wpdb;
        $uid = OUS_Debug::get_or_create_test_user('bhc_quiz_average_suite', false);
        $table = BHC_Tables::progress();
        $lesson_a = 999999101;
        $lesson_b = 999999102;

        $course_id = wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'publish', 'post_title' => 'BHC Test Suite Fixture Course'], true);
        if (is_wp_error($course_id)) {
            return [['name' => 'BHC_TestSuite quiz-average fixture course insert failed', 'pass' => false, 'message' => '']];
        }
        update_post_meta($course_id, '_bhc_lesson_order', [$lesson_a, $lesson_b]);

        $wpdb->delete($table, ['user_id' => $uid, 'lesson_id' => $lesson_a]);
        $wpdb->delete($table, ['user_id' => $uid, 'lesson_id' => $lesson_b]);

        $rows[] = OUS_TestRunner::assert_same(
            null, BHC_Progress::course_quiz_average($uid, $course_id),
            'course_quiz_average(): a student with zero quiz attempts in this course returns null, never a bare 0%'
        );

        // Only the quiz step (non-NULL score) counts toward the average.
        BHC_Progress::mark_step_complete($uid, $lesson_a, 0, 80, true, wp_json_encode(['score' => 80, 'passed' => true, 'questions' => []]));
        BHC_Progress::mark_step_complete($uid, $lesson_a, 1, null, null, null);
        $rows[] = OUS_TestRunner::assert_same(
            80, BHC_Progress::course_quiz_average($uid, $course_id),
            'course_quiz_average(): a single scored quiz step is the average on its own; the plain (NULL-score) step is correctly excluded'
        );

        BHC_Progress::mark_step_complete($uid, $lesson_b, 0, 100, true, wp_json_encode(['score' => 100, 'passed' => true, 'questions' => []]));
        $rows[] = OUS_TestRunner::assert_same(
            90, BHC_Progress::course_quiz_average($uid, $course_id),
            'course_quiz_average(): averages across every quiz step in the course (80 + 100) / 2 = 90, catching an int-division or wrong-scope regression'
        );

        // A retry overwrites the same row; the average reflects the new score.
        BHC_Progress::mark_step_complete($uid, $lesson_a, 0, 60, false, wp_json_encode(['score' => 60, 'passed' => false, 'questions' => []]));
        $rows[] = OUS_TestRunner::assert_same(
            80, BHC_Progress::course_quiz_average($uid, $course_id),
            'course_quiz_average(): a retry replaces the prior score for that step rather than being averaged as a second data point (60 + 100) / 2 = 80'
        );

        // Cleanup.
        $wpdb->delete($table, ['user_id' => $uid, 'lesson_id' => $lesson_a]);
        $wpdb->delete($table, ['user_id' => $uid, 'lesson_id' => $lesson_b]);
        wp_delete_post($course_id, true);

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private static function run_achievement_tests(): array {
        $rows = [];
        global $wpdb;
        $uid = OUS_Debug::get_or_create_test_user('bhc_achievements_suite', false);
        $table = BHC_Tables::achievements();
        $wpdb->delete($table, ['user_id' => $uid]);

        $rows[] = OUS_TestRunner::assert_true(
            BHC_Achievements::award($uid, BHC_Achievements::FIRST_QUIZ_ACED),
            'award(): a brand-new achievement is newly earned (returns true)'
        );
        $rows[] = OUS_TestRunner::assert_false(
            BHC_Achievements::award($uid, BHC_Achievements::FIRST_QUIZ_ACED),
            'award(): awarding the same global achievement twice is a no-op the second time — the UNIQUE KEY, not an application-level check, is what enforces this'
        );
        $rows[] = OUS_TestRunner::assert_true(
            BHC_Achievements::has($uid, BHC_Achievements::FIRST_QUIZ_ACED),
            'has(): reads back the award just made'
        );

        // maybe_award_quiz_aced() — the mark_step_complete() hook point.
        $wpdb->delete($table, ['user_id' => $uid, 'achievement_key' => BHC_Achievements::FIRST_QUIZ_ACED]);
        BHC_Achievements::maybe_award_quiz_aced($uid, 90);
        $rows[] = OUS_TestRunner::assert_false(
            BHC_Achievements::has($uid, BHC_Achievements::FIRST_QUIZ_ACED),
            'maybe_award_quiz_aced(): a 90% score does not award — only a perfect 100 counts as "aced"'
        );
        BHC_Achievements::maybe_award_quiz_aced($uid, 100);
        $rows[] = OUS_TestRunner::assert_true(
            BHC_Achievements::has($uid, BHC_Achievements::FIRST_QUIZ_ACED),
            'maybe_award_quiz_aced(): a 100% score awards first_quiz_aced'
        );

        // on_course_completed(): per-course distinction, then "3 courses mastered" on the
        // third. One fixture course is deliberately below the threshold.
        $progress_table = BHC_Tables::progress();
        $course_ids = [];
        $lesson_ids = [999999201, 999999202, 999999203, 999999204];
        for ($i = 0; $i < 4; $i++) {
            $course_id = wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'publish', 'post_title' => 'BHC Achievements Suite Fixture Course ' . $i], true);
            if (is_wp_error($course_id)) {
                return array_merge($rows, [['name' => 'BHC_TestSuite achievements fixture course insert failed', 'pass' => false, 'message' => '']]);
            }
            $course_ids[] = $course_id;
            update_post_meta($course_id, '_bhc_lesson_order', [$lesson_ids[$i]]);
            $wpdb->delete($progress_table, ['user_id' => $uid, 'lesson_id' => $lesson_ids[$i]]);
        }

        // Course 0: below the distinction threshold — no badge.
        BHC_Progress::mark_step_complete($uid, $lesson_ids[0], 0, 80, true, wp_json_encode(['score' => 80, 'passed' => true, 'questions' => []]));
        BHC_Achievements::on_course_completed($uid, $course_ids[0]);
        $rows[] = OUS_TestRunner::assert_false(
            BHC_Achievements::has($uid, BHC_Achievements::COURSE_DISTINCTION, $course_ids[0]),
            'on_course_completed(): an 80% quiz average (below the 90% default threshold) does not earn course_distinction'
        );

        // Distinction earned, but "3 mastered" waits for the third.
        BHC_Progress::mark_step_complete($uid, $lesson_ids[1], 0, 95, true, wp_json_encode(['score' => 95, 'passed' => true, 'questions' => []]));
        BHC_Achievements::on_course_completed($uid, $course_ids[1]);
        $rows[] = OUS_TestRunner::assert_true(
            BHC_Achievements::has($uid, BHC_Achievements::COURSE_DISTINCTION, $course_ids[1]),
            'on_course_completed(): a 95% quiz average earns course_distinction for that course'
        );
        $rows[] = OUS_TestRunner::assert_false(
            BHC_Achievements::has($uid, BHC_Achievements::COURSES_MASTERED_3),
            'on_course_completed(): courses_mastered_3 does not fire after only 1 distinction'
        );

        BHC_Progress::mark_step_complete($uid, $lesson_ids[2], 0, 92, true, wp_json_encode(['score' => 92, 'passed' => true, 'questions' => []]));
        BHC_Achievements::on_course_completed($uid, $course_ids[2]);
        $rows[] = OUS_TestRunner::assert_true(
            BHC_Achievements::has($uid, BHC_Achievements::COURSE_DISTINCTION, $course_ids[2]),
            'on_course_completed(): a 2nd course clears the threshold and earns its own distinction'
        );
        $rows[] = OUS_TestRunner::assert_false(
            BHC_Achievements::has($uid, BHC_Achievements::COURSES_MASTERED_3),
            'on_course_completed(): courses_mastered_3 still does not fire after only 2 distinctions'
        );

        BHC_Progress::mark_step_complete($uid, $lesson_ids[3], 0, 100, true, wp_json_encode(['score' => 100, 'passed' => true, 'questions' => []]));
        BHC_Achievements::on_course_completed($uid, $course_ids[3]);
        $rows[] = OUS_TestRunner::assert_true(
            BHC_Achievements::has($uid, BHC_Achievements::COURSE_DISTINCTION, $course_ids[3]),
            'on_course_completed(): a 3rd course also clears the threshold and earns its own distinction'
        );
        $rows[] = OUS_TestRunner::assert_true(
            BHC_Achievements::has($uid, BHC_Achievements::COURSES_MASTERED_3),
            'on_course_completed(): the 3rd distinction rolls up into courses_mastered_3'
        );

        // Cleanup.
        foreach ($lesson_ids as $lid) $wpdb->delete($progress_table, ['user_id' => $uid, 'lesson_id' => $lid]);
        foreach ($course_ids as $cid) wp_delete_post($cid, true);
        $wpdb->delete($table, ['user_id' => $uid]);

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private static function run_leaderboard_tests(): array {
        $rows = [];
        global $wpdb;
        $progress_table = BHC_Tables::progress();
        $enroll_table = BHC_Tables::enrollments();
        $lesson_id = 999999301;

        $course_id = wp_insert_post(['post_type' => 'bh_course', 'post_status' => 'publish', 'post_title' => 'BHC Leaderboard Suite Fixture Course'], true);
        if (is_wp_error($course_id)) {
            return [['name' => 'BHC_TestSuite leaderboard fixture course insert failed', 'pass' => false, 'message' => '']];
        }
        update_post_meta($course_id, '_bhc_lesson_order', [$lesson_id]);

        $uid_a = OUS_Debug::get_or_create_test_user('bhc_leaderboard_a', false);
        $uid_b = OUS_Debug::get_or_create_test_user('bhc_leaderboard_b', false);
        $uid_c = OUS_Debug::get_or_create_test_user('bhc_leaderboard_c', false);
        foreach ([$uid_a, $uid_b, $uid_c] as $uid) $wpdb->delete($progress_table, ['user_id' => $uid, 'lesson_id' => $lesson_id]);

        $rows[] = OUS_TestRunner::assert_false(
            BHC_Leaderboard::is_enabled($course_id),
            'is_enabled(): off by default on a freshly-created course'
        );
        update_post_meta($course_id, '_bhc_leaderboard_enabled', 1);
        $rows[] = OUS_TestRunner::assert_true(
            BHC_Leaderboard::is_enabled($course_id),
            'is_enabled(): reads back the opt-in checkbox once set'
        );

        // A=100 (rank 1); B and C tie at 80 (both rank 2).
        $wpdb->insert($enroll_table, ['user_id' => $uid_a, 'course_id' => $course_id]);
        $wpdb->insert($enroll_table, ['user_id' => $uid_b, 'course_id' => $course_id]);
        $wpdb->insert($enroll_table, ['user_id' => $uid_c, 'course_id' => $course_id]);
        BHC_Progress::mark_step_complete($uid_a, $lesson_id, 0, 100, true, wp_json_encode(['score' => 100, 'passed' => true, 'questions' => []]));
        BHC_Progress::mark_step_complete($uid_b, $lesson_id, 0, 80, true, wp_json_encode(['score' => 80, 'passed' => true, 'questions' => []]));
        BHC_Progress::mark_step_complete($uid_c, $lesson_id, 0, 80, true, wp_json_encode(['score' => 80, 'passed' => true, 'questions' => []]));

        $scores = BHC_Leaderboard::top_scorers($course_id);
        $rows[] = OUS_TestRunner::assert_same(3, count($scores), 'top_scorers(): all 3 enrolled students who attempted a quiz appear');
        $rows[] = OUS_TestRunner::assert_same(1, $scores[0]['rank'] ?? null, 'top_scorers(): the 100% score is rank 1');
        $ranks_by_user = [];
        foreach ($scores as $s) $ranks_by_user[$s['user_id']] = $s['rank'];
        $rows[] = OUS_TestRunner::assert_same(2, $ranks_by_user[$uid_b] ?? null, 'top_scorers(): a tied 80% score is rank 2, not 3');
        $rows[] = OUS_TestRunner::assert_same(2, $ranks_by_user[$uid_c] ?? null, 'top_scorers(): both tied students share rank 2');

        // A lower score after a 2-way tie lands on rank 4.
        $uid_d = OUS_Debug::get_or_create_test_user('bhc_leaderboard_d', false);
        $wpdb->delete($progress_table, ['user_id' => $uid_d, 'lesson_id' => $lesson_id]);
        $wpdb->insert($enroll_table, ['user_id' => $uid_d, 'course_id' => $course_id]);
        BHC_Progress::mark_step_complete($uid_d, $lesson_id, 0, 50, false, wp_json_encode(['score' => 50, 'passed' => false, 'questions' => []]));
        $scores = BHC_Leaderboard::top_scorers($course_id);
        $ranks_by_user = [];
        foreach ($scores as $s) $ranks_by_user[$s['user_id']] = $s['rank'];
        $rows[] = OUS_TestRunner::assert_same(4, $ranks_by_user[$uid_d] ?? null, 'top_scorers(): the next distinct score after a 2-way tie is rank 4, correctly accounting for both tied positions above it');

        // A student with no quiz attempts doesn't occupy a slot.
        $uid_e = OUS_Debug::get_or_create_test_user('bhc_leaderboard_e', false);
        $wpdb->delete($progress_table, ['user_id' => $uid_e, 'lesson_id' => $lesson_id]);
        $wpdb->insert($enroll_table, ['user_id' => $uid_e, 'course_id' => $course_id]);
        $scores = BHC_Leaderboard::top_scorers($course_id);
        $rows[] = OUS_TestRunner::assert_same(4, count($scores), 'top_scorers(): an enrolled student with zero quiz attempts is excluded entirely, never a bare 0%');

        // Cleanup.
        foreach ([$uid_a, $uid_b, $uid_c, $uid_d, $uid_e] as $uid) {
            $wpdb->delete($progress_table, ['user_id' => $uid, 'lesson_id' => $lesson_id]);
            $wpdb->delete($enroll_table, ['user_id' => $uid, 'course_id' => $course_id]);
        }
        wp_delete_post($course_id, true);

        return $rows;
    }
}
