<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Services;

final class TranslationDictionary
{
  /**
     * Japanese translations.
     *
     * @var array<string,string>
     */
  private const JA = [
  
  // General
  'Settings'      => '設定',
  'Preview'       => 'プレビュー',
  'Templates'     => 'テンプレート',
  'Statistics'    => '統計',
  'Analysis'      => '分析',
  'Logs'          => 'ログ',
  'Import'        => 'インポート',
  'Export'        => 'エクスポート',
  'Tools'         => 'ツール',
  'Help'          => 'ヘルプ',
  
  // Common
  'Save Changes'  => '変更を保存',
  'Enabled'       => '有効',
  'Disabled'      => '無効',
  'Yes'           => 'はい',
  'No'            => 'いいえ',
  
  // Content
  'Title'         => 'タイトル',
  'Content'       => '本文',
  'URL'           => 'URL',
  'Hashtags'      => 'ハッシュタグ',
  'Category'      => 'カテゴリー',
  // Buttons
  'Save'                         => '保存',
  'Cancel'                       => 'キャンセル',
  'Delete'                       => '削除',
  'Edit'                         => '編集',
  'Update'                       => '更新',
  'Create'                       => '作成',
  'Generate'                     => '生成',
  'Build'                        => 'ビルド',
  'Run'                          => '実行',
  'Reset'                        => 'リセット',
  'Apply'                        => '適用',
  'Close'                        => '閉じる',
  
  // Status
  'Success'                      => '成功',
  'Error'                        => 'エラー',
  'Warning'                      => '警告',
  'Information'                  => '情報',
  'Completed'                    => '完了',
  'Failed'                       => '失敗',
  'Ready'                        => '準備完了',
  'Processing'                   => '処理中',
  'Loading'                      => '読み込み中',
  
  // Language Builder
  'Language Builder' => '言語ビルダー',
  'Generate Translation Files'   => '翻訳ファイルを生成',
  'Translation files generated successfully.'
  => '翻訳ファイルを正常に生成しました。',
  'Translation Guide'            => '翻訳ガイド',
  'Output Files'                 => '生成ファイル',
  'Translation Template'         => '翻訳テンプレート',
  
  // System
  'System Information'           => 'システム情報',
  'Maintenance'                  => 'メンテナンス',
  'Clear Cache'                  => 'キャッシュを削除',
  'Version'                      => 'バージョン',
  'Plugin'                       => 'プラグイン',
  'Status'                       => '状態',
  'Configuration'                => '設定情報',
  'General'                      => '一般',
  'Options'       => 'オプション',
  
  // Jetpack Social
  'Facebook'         => 'Facebook',
  'Jetpack Social'   => 'Jetpack Social',
  'Post'             => '投稿',
  'Posts'            => '投稿',
  'Article'          => '記事',
  'Article URL'      => '記事URL',
  'Template Engine'  => 'テンプレートエンジン',
  
  // Admin
  'Dashboard'                    => 'ダッシュボード',
  'Administration'              => '管理',
  'Administrator'               => '管理者',
  'Users'                       => 'ユーザー',
  'User'                        => 'ユーザー',
  'Role'                        => '権限',
  'Permissions'                 => '権限',
  'Appearance'                  => '外観',
  'Menu'                        => 'メニュー',
  'Menus'                       => 'メニュー',
  'Widgets'                     => 'ウィジェット',
  'Plugin Settings'             => 'プラグイン設定',
  'General Settings'            => '一般設定',
  'Advanced Settings'           => '詳細設定',
  'Save Settings'               => '設定を保存',
  'Reset Settings'              => '設定をリセット',
  'Restore Defaults'            => '初期設定に戻す',
  'Search'                      => '検索',
  'Filter'                      => 'フィルター',
  'Refresh'                     => '再読み込み',
  'Reload'                      => '再読み込み',
  'Back'                        => '戻る',
  'Back to Post Editor'         => '投稿編集画面に戻る',
  'Next'                        => '次へ',
  'Previous'                    => '前へ',
  'Finish'                      => '完了',
  
  // REST API
  'REST API'                    => 'REST API',
  'API'                         => 'API',
  'Endpoint'                    => 'エンドポイント',
  'Request'                     => 'リクエスト',
  'Response'                    => 'レスポンス',
  'Token'                       => 'トークン',
  'Authentication'              => '認証',
  'Authorization'               => '認可',
  'Access Denied'               => 'アクセスが拒否されました',
  'Permission Denied'           => '権限がありません',
  'Invalid Request'             => '無効なリクエスト',
  'Request Failed'              => 'リクエストに失敗しました',
  'Bad Request'                 => '不正なリクエスト',
  'Not Found'                   => '見つかりません',
  'Internal Server Error'       => 'サーバー内部エラー',
  'Method Not Allowed'          => '許可されていないメソッドです',
  'Nonce Verification Failed'   => 'Nonce認証に失敗しました',
  
  // Validation
  'Field'                       => '項目',
  'Required'                    => '必須',
  'Optional'                    => '任意',
  'Missing Value'               => '値がありません',
  'Invalid Value'               => '無効な値',
  'Empty Value'                 => '空の値',
  'Duplicate'                   => '重複',
  'Already Exists'              => '既に存在します',
  'Does Not Exist'              => '存在しません',
  'Unknown Error'               => '不明なエラー',
  
  // Messages
  'Please wait...'              => 'しばらくお待ちください…',
  'Loading...'                  => '読み込み中…',
  'Saving...'                   => '保存中…',
  'Processing...'               => '処理中…',
  'Completed Successfully'      => '正常に完了しました',
  'Operation Completed'         => '処理が完了しました',
  'Operation Failed'            => '処理に失敗しました',
  'Changes Saved.'              => '変更を保存しました。',
  'Nothing to Update.'          => '更新する内容はありません。',
  'No Data Found.'              => 'データが見つかりません。',
  'Cache Cleared.'              => 'キャッシュを削除しました。',
  
  // Error messages
  '%s is required.'                     => '%s は必須です。',
  '%s is invalid.'                      => '%s が無効です。',
  '%s already exists.'                  => '%s は既に存在します。',
  '%s was not found.'                   => '%s が見つかりません。',
  '%d log entries are available.'       => '%d 件のログがあります。',
  '%d files processed.'                 => '%d 件のファイルを処理しました。',
  '%d translation strings found.' => '%d 件の翻訳文字列を検出しました。',
  
  // Settings Page
  'Post Prefix'      => '投稿前文',
  'Show URL'         => 'URLを表示',
  'Show Excerpt'     => '本文抜粋を表示',
  'Use Categories'   => 'カテゴリーを使用',
  'Use Post Tags'    => '投稿タグを使用',
  'Maximum Hashtags' => '最大ハッシュタグ数',
  'Set the maximum hashtag count separately for each social network. Existing settings are used as the initial fallback.' => '各SNSごとに最大ハッシュタグ数を個別に設定できます。既存の設定値が初期値として使用されます。',
  'Recommended: %d hashtags' => '推奨：%d個',
  'The recommended count is shown below each social network name. Set the maximum hashtag count you want to allow for each network. 0 means no hashtags are allowed.' => '推奨数は各SNS名の下に表示されます。各SNSで許可する最大ハッシュタグ数を設定してください。0にするとハッシュタグは使用できません。',
  'Title Length'     => 'タイトル文字数',
  'Trim Title'       => 'タイトルを短縮',
  
  // -----------------------------------------------------------------
  // Tools
  // -----------------------------------------------------------------
  
  'Export Settings' => 'エクスポート設定',
  'Import Settings' => 'インポート設定',
  'Export Format' => 'エクスポート形式',
  'Import Format' => 'インポート形式',
  'Stored Options' => '保存済みオプション',
  
  'Export JSON' => 'JSONをエクスポート',
  'Import JSON' => 'JSONをインポート',
  'Copy JSON' => 'JSONをコピー',
  'Preview JSON' => 'JSONをプレビュー',
  
  'Export Preview' => 'エクスポートプレビュー',
  'Import Preview' => 'インポートプレビュー',
  
  'Download your plugin settings as a backup file.'
  => 'プラグイン設定をバックアップファイルとしてダウンロードします。',
  
  'Import a previously exported settings file.'
  => '以前エクスポートした設定ファイルをインポートします。',
  
  'Choose File' => 'ファイルを選択',
  'Select File' => 'ファイルを選択',
  
  'Validate' => '検証',
  'Validate JSON' => 'JSONを検証',
  
  'Clear' => 'クリア',
  'Clear Log' => 'ログをクリア',
  'Clear Logs' => 'ログをクリア',
  
  'Download' => 'ダウンロード',
  'Upload' => 'アップロード',
  
  'Backup' => 'バックアップ',
  'Restore' => '復元',
  
  'Import completed successfully.'
  => 'インポートが正常に完了しました。',
  
  'Export completed successfully.'
  => 'エクスポートが正常に完了しました。',
  
  'Invalid JSON.'
  => 'JSONの形式が正しくありません。',
  
  'No settings found.'
  => '設定が見つかりません。',
  
  'No file selected.'
  => 'ファイルが選択されていません。',
  
  'Please choose a file.'
  => 'ファイルを選択してください。',
  
  'System Status' => 'システム状態',
  'Environment' => '実行環境',
  'PHP Version' => 'PHPバージョン',
  'WordPress Version' => 'WordPressバージョン',
  
  'Translation Loaded' => '翻訳読込',
  'Language Files' => '言語ファイル',
  
  'Available' => '利用可能',
  'Unavailable' => '利用不可',
  
  'Enabled Features' => '有効な機能',
  'Disabled Features' => '無効な機能',

  // Complete source-string translations for the LTS Final UI.
  '%s is too long.' => '%s が長すぎます。',
  '%s is too short.' => '%s が短すぎます。',
  '%s must be an integer.' => '%s は整数である必要があります。',
  'Always export your current settings before importing.' => 'インポート前に現在の設定を必ずエクスポートしてください。',
  'Always test your social message using the Preview module before publishing.' => '公開前にプレビューモジュールで投稿文を確認してください。',
  'An unexpected error occurred.' => '予期しないエラーが発生しました。',
  'Architecture' => 'アーキテクチャ',
  'Attach exported settings when reporting issues.' => '問題を報告する際は、エクスポートした設定を添付してください。',
  'Authentication required.' => '認証が必要です。',
  'Author' => '著者',
  'Available Placeholders' => '使用できる置換タグ',
  'Back up your settings before upgrading.' => 'アップグレード前に設定をバックアップしてください。',
  'Bluesky' => 'Bluesky',
  'Can I customize hashtags?' => 'ハッシュタグをカスタマイズできますか？',
  'Categories' => 'カテゴリー',
  'Changelog' => '変更履歴',
  'Characters' => '文字数',
  'Characters: %d' => '文字数：%d',
  'Check' => '確認',
  'Check the debug log.' => 'デバッグログを確認してください。',
  'Clear the plugin cache after major upgrades.' => '大きなアップグレード後はプラグインのキャッシュを削除してください。',
  'Clear the plugin cache.' => 'プラグインのキャッシュを削除してください。',
  'Common Solutions' => '一般的な解決方法',
  'Compatibility' => '互換性',
  'Configure your connected social networks.' => '接続しているSNSを設定します。',
  'Consider adding a URL to the article.' => '記事にURLを追加することをおすすめします。',
  'Consider shortening the message.' => '投稿文を短くすることをおすすめします。',
  'Context' => 'コンテキスト',
  'Copied.' => 'コピーしました。',
  'Copy' => 'コピー',
  'Copy System Info' => 'システム情報をコピー',
  'Copy System Information' => 'システム情報をコピー',
  'Current Release' => '現在のリリース',
  'Current Value' => '現在の値',
  'Current template used to generate the social message.' => '現在、SNS投稿文の生成に使用しているテンプレートです。',
  'Customize the posting template.' => '投稿テンプレートをカスタマイズします。',
  'Date' => '日付',
  'Debug' => '詳細情報',
  'Debug Information' => 'デバッグ情報',
  'Debug Mode' => 'デバッグモード',
  'Description' => '説明',
  'Diagnostic Actions' => '診断操作',
  'Does this plugin require Jetpack Social?' => 'このプラグインにはJetpack Socialが必要ですか？',
  'Download Logs' => 'ログをダウンロード',
  'Enable WP_DEBUG before reporting technical problems.' => '技術的な問題を報告する前に、WP_DEBUGを有効にしてください。',
  'Environment Status' => '環境状態',
  'Environment Summary' => '環境概要',
  'Environment information useful for troubleshooting and support.' => 'トラブルシューティングやサポートに役立つ環境情報です。',
  'Excerpt' => '抜粋',
  'Export your settings regularly to create backups.' => '設定を定期的にエクスポートしてバックアップを作成してください。',
  'Facebook Preview' => 'Facebookプレビュー',
  'Follow these recommendations before requesting support.' => 'サポートに問い合わせる前に、次の推奨事項を確認してください。',
  'Follow these steps to configure Post Customizer for Jetpack Social.' => '以下の手順でSNS投稿カスタマイザーを設定してください。',
  'Frequently Asked Questions' => 'よくある質問',
  'Frequently asked questions about Post Customizer for Jetpack Social.' => 'SNS投稿カスタマイザーに関するよくある質問です。',
  'Generate POT and PO translation files.' => 'POT・PO翻訳ファイルを生成します。',
  'Generate Preview' => 'プレビューを生成',
  'Generate a preview before publishing.' => '公開前にプレビューを生成してください。',
  'Generated Hashtags' => '生成されたハッシュタグ',
  'Generated Social Message' => '生成された投稿文',
  'Generated:' => '生成日時：',
  'Generating preview...' => 'プレビューを生成しています…',
  'Getting Started' => 'はじめに',
  'Go to Support' => 'サポートへ',
  'Hashtags: %d' => 'ハッシュタグ数：%d',
  'Help Home' => 'ヘルプトップ',
  'Helpful Resources' => '役立つ情報',
  'If your question is not answered here, please review the Troubleshooting section or contact support.' => '質問への回答が見つからない場合は、トラブルシューティングを確認するか、サポートへお問い合わせください。',
  'Import Status' => 'インポート状態',
  'Import a previously exported JSON settings file.' => '以前にエクスポートしたJSON設定ファイルをインポートします。',
  'Important' => '重要',
  'Importing replaces existing plugin settings.' => 'インポートすると現在のプラグイン設定が置き換えられます。',
  'Include your system information when requesting support.' => 'サポートに問い合わせる際は、システム情報を添えてください。',
  'Install and activate Jetpack Social.' => 'Jetpack Socialをインストールして有効化してください。',
  'Installed Version' => 'インストール済みバージョン',
  'Invalid JSON files will be rejected.' => '無効なJSONファイルは拒否されます。',
  'Invalid post ID.' => '投稿IDが無効です。',
  'Invalid security nonce.' => 'セキュリティ認証値が無効です。',
  'Invalid security token.' => 'セキュリティトークンが無効です。',
  'Invalid value for %s.' => '%s の値が無効です。',
  'JSON' => 'JSON',
  'Post Customizer for Jetpack Social' => 'Jetpack Social投稿カスタマイザー',
  'Social post generation completed' => 'SNS投稿文の生成が完了しました',
  'Post Customizer for Jetpack Social - Logs' => 'SNS投稿カスタマイザー - ログ',
  'Post Customizer for Jetpack Social is temporarily unavailable.' => 'SNS投稿カスタマイザーは一時的に利用できません。',
  'Jetpack Social Preview' => 'Jetpack Socialプレビュー',
  'Jetpack Social投稿カスタマイザー: Autoloader.php が見つかりません。' => 'Jetpack Social投稿カスタマイザー: Autoloader.php が見つかりません。',
  'Jetpack Social投稿カスタマイザーの初期化に失敗しました。' => 'Jetpack Social投稿カスタマイザーの初期化に失敗しました。',
  'Keep Jetpack Social and WordPress updated for the best compatibility.' => '互換性を保つため、Jetpack SocialとWordPressを最新の状態にしてください。',
  'Language Builder failed.' => '言語ビルダーに失敗しました。',
  'Last Generated:' => '最終生成日時：',
  'Latest Changes' => '最新の変更',
  'Level' => 'レベル',
  'Lines' => '行数',
  'Locale' => 'ロケール',
  'Log Entries' => 'ログ件数',
  'Maximum Upload Size' => '最大アップロードサイズ',
  'Memory Limit' => 'メモリ上限',
  'Message' => 'メッセージ',
  'Message Statistics' => '投稿文の統計',
  'Network Analysis' => 'SNS別分析',
  'No FAQ items are currently available.' => '現在、利用できるFAQ項目はありません。',
  'No analysis available.' => '分析データはありません。',
  'No changelog information is available.' => '変更履歴の情報はありません。',
  'No hashtags generated.' => 'ハッシュタグは生成されていません。',
  'No log entries found.' => 'ログは見つかりませんでした。',
  'No logs found.' => 'ログはありません。',
  'No results found.' => '結果が見つかりませんでした。',
  'No setup instructions are available.' => '設定手順はありません。',
  'No statistics available.' => '統計情報はありません。',
  'No template configured.' => 'テンプレートが設定されていません。',
  'No template variables available.' => '利用できるテンプレート変数はありません。',
  'No troubleshooting information is available.' => 'トラブルシューティング情報はありません。',
  'Not scheduled' => '未スケジュール',
  'Object Cache' => 'オブジェクトキャッシュ',
  'Only JSON files exported from Post Customizer for Jetpack Social are supported.' => 'Jetpack Social投稿カスタマイザーからエクスポートしたJSONファイルのみ対応しています。',
  'Only administrator users can perform imports.' => 'インポートを実行できるのは管理者のみです。',
  'Open Dashboard' => 'ダッシュボードを開く',
  'Open Settings' => '設定を開く',
  'Open Tools' => 'ツールを開く',
  'Optimize' => '最適化',
  'Overall' => '総合',
  'Overall Score' => '総合スコア',
  'PHP' => 'PHP',
  'PHP 8.1+' => 'PHP 8.1以上',
  'PHP Memory Limit' => 'PHPメモリ上限',
  'Permalink' => 'パーマリンク',
  'Permission denied.' => '権限がありません。',
  'Placeholder' => 'プレースホルダー',
  'Plugin Version' => 'プラグインバージョン',
  'Post Title' => '投稿タイトル',
  'Preview Generator' => 'プレビュー生成',
  'Preview Module' => 'プレビューモジュール',
  'Preview controller is unavailable.' => 'プレビューコントローラーを利用できません。',
  'Preview updated.' => 'プレビューを更新しました。',
  'Publish Date' => '公開日',
  'Publish Time' => '公開時刻',
  'Quick Actions' => 'クイック操作',
  'Quick Navigation' => 'クイックナビゲーション',
  'Recent Logs' => '最近のログ',
  'Recommendations' => '改善提案',
  'Reduce the number of hashtags.' => 'ハッシュタグの数を減らすことをおすすめします。',
  'Rendered Result' => '生成結果',
  'Required PHP extension is missing:' => '必要なPHP拡張機能がありません：',
  'Requires PHP %s or later.' => 'PHP %s 以上が必要です。',
  'Requires WordPress %s or later.' => 'WordPress %s 以上が必要です。',
  'Reset Plugin' => 'プラグインをリセット',
  'Review the changelog after every update.' => '更新後は変更履歴を確認してください。',
  'Run Diagnostics' => '診断を実行',
  'Run Scheduler' => 'スケジューラーを実行',
  'Run maintenance tasks and diagnose the plugin environment.' => 'メンテナンス処理を実行し、プラグインの環境を診断します。',
  'Run the diagnostics tool if you encounter unexpected behavior.' => '予期しない動作が発生した場合は診断ツールを実行してください。',
  'Run the diagnostics tool.' => '診断ツールを実行します。',
  'Sample Post' => 'サンプル投稿',
  'Saved Options' => '保存済みオプション',
  'Saved content will be reflected in the Jetpack Social message.' => '保存した内容はJetpack Socialの投稿文に反映されます。',
  'Scheduler' => 'スケジューラー',
  'Security nonce is missing.' => 'セキュリティ認証値がありません。',
  'Settings saved.' => '設定を保存しました。',
  'Short URL' => '短縮URL',
  'Site Language' => 'サイト言語',
  'Site Name' => 'サイト名',
  'Site URL' => 'サイトURL',
  'Social Message Preview' => 'SNS投稿文プレビュー',
  'Social Network Scores' => 'SNS別スコア',
  'Still Need Help?' => 'まだ解決しませんか？',
  'Support' => 'サポート',
  'Support Information' => 'サポート情報',
  'System Summary' => 'システム概要',
  'Tag' => 'タグ',
  'Tags' => 'タグ',
  'Template' => 'テンプレート',
  'Template Variables' => 'テンプレート変数',
  'The site is currently in maintenance mode.' => '現在、サイトはメンテナンスモードです。',
  'These values are available when rendering message templates.' => 'これらの値は投稿テンプレートの生成時に利用できます。',
  'This is a preview generated by JSPC.' => 'これはJSPCが生成したプレビューです。',
  'This message looks well balanced.' => 'この投稿文はバランスよくまとまっています。',
  'Threads' => 'Threads',
  'Timezone' => 'タイムゾーン',
  'Tips' => 'ヒント',
  'Too many requests. Please try again later.' => 'リクエストが多すぎます。しばらくしてからもう一度お試しください。',
  'Troubleshooting' => 'トラブルシューティング',
  'URLs' => 'URL数',
  'Unable to generate preview.' => 'プレビューを生成できませんでした。',
  'Upgrade Notes' => 'アップグレードに関する注意',
  'Use the following information to diagnose common problems.' => '一般的な問題を診断するには、次の情報を使用してください。',
  'Validation' => '検証',
  'Variable' => '変数',
  'Verify Jetpack Social is connected.' => 'Jetpack Socialが接続されていることを確認してください。',
  'Version %s' => 'バージョン %s',
  'View "%s" could not be loaded.' => 'ビュー「%s」を読み込めませんでした。',
  'View "%s" was not found.' => 'ビュー「%s」が見つかりません。',
  'Waiting for import.' => 'インポート待機中です。',
  'Welcome to the dashboard.' => 'ダッシュボードへようこそ。',
  'When requesting support, include the system information shown above.' => 'サポートに問い合わせる際は、上記のシステム情報を添えてください。',
  'WordPress' => 'WordPress',
  'WordPress 6.x+, PHP 8.1+' => 'WordPress 6.x以上、PHP 8.1以上',
  'Words' => '単語数',
  'Yes. Hashtag generation can be configured from Settings.' => 'はい。ハッシュタグ生成は「設定」から変更できます。',
  'Yes. Jetpack Social must be installed and configured.' => 'はい。Jetpack Socialをインストールして設定する必要があります。',
  'You do not have permission to access this page.' => 'このページにアクセスする権限がありません。',
  'You do not have permission to access this resource.' => 'このリソースにアクセスする権限がありません。',
  'You do not have permission to perform this action.' => 'この操作を実行する権限がありません。',
  
  'The hashtag count in these statistics and the "Hashtags" section are reference values based on the current common Preview message (Facebook-based). For actual values for each social network, see the "SNS Analysis" section below.' => 'この統計のハッシュタグ数と「ハッシュタグ数」セクションは、現在の共通プレビューメッセージ（Facebook基準）に基づく参考値です。各SNSの実際の値については、下の「SNS別分析」をご確認ください。',
  'The character limit is based on official Jetpack Social documentation. When no official limit is confirmed for hashtag or URL counts, only the current value is displayed.' => '文字数上限はJetpack Socialの公式ドキュメントに基づいています。ハッシュタグ数またはURL数の公式な上限が確認できない場合は、現在値のみを表示します。',
  'Improvement Suggestions' => '改善提案',
  'Generated At' => '生成日時',
  'Post Customizer for Jetpack Social の初期化に失敗しました。' => 'SNS投稿カスタマイザーの初期化に失敗しました。',
  'Post Customizer for Jetpack Social: Autoloader.php が見つかりません。' => 'SNS投稿カスタマイザー：Autoloader.phpが見つかりません。',
  '不明なTools操作です。' => '不明なツール操作です。',
];
  
  /**
     * Translate string.
     */
  public function translate(string $text, string $locale = 'ja_JP'): string
  {
    if ('ja_JP' === $locale) {
      return self::JA[$text] ?? $text;
    }

    return LocaleCatalog::translations($locale)[$text] ?? $text;
  }

  public function all(string $locale = 'ja_JP'): array
  {
    if ('ja_JP' === $locale) {
      return self::JA;
    }

    return LocaleCatalog::translations($locale);
  }

  public static function supportedLocales(): array
  {
    return LocaleCatalog::locales();
  }
}