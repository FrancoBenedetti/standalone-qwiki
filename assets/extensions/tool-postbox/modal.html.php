<?php
/**
 * Standalone Qwiki - Document Postbox Extension Modal
 * 
 * Included by ExtensionManager::renderUtilityModals()
 */
use Qwiki\Core\Auth;
use Qwiki\Core\Config;

$isPostboxAdmin = Auth::isAdmin();
$postboxToken = $isPostboxAdmin ? Config::getPostboxToken() : '';
$baseUrl = Config::getBaseUrl();
$endpointUrl = $baseUrl . 'api/admin.php?action=ext_postbox_receive';
?>
<div class="modal-overlay" id="modal-postbox" style="z-index: 1060;">
    <div class="modal-card postbox-modal-card" style="max-width: 900px; width: 95%;">
        <!-- Modal Header -->
        <div class="modal-header">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <h3 style="margin: 0; display: flex; align-items: center; gap: 0.5rem;">
                    <span>📬</span> <?= htmlspecialchars(__('ext_postbox.title', 'Document Postbox')) ?>
                </h3>
                <span class="doc-badge badge-md" id="postbox-unread-badge" style="display: none; background: #3b82f6; color: #fff;"><?= htmlspecialchars(__('ext_postbox.zero_inbound', '0 Inbound')) ?></span>
            </div>
            <button class="modal-close" data-close="modal-postbox" aria-label="<?= htmlspecialchars(__('common.close', 'Close')) ?>">&times;</button>
        </div>

        <!-- Tab Navigation -->
        <div class="postbox-nav-tabs">
            <button type="button" class="postbox-tab-btn active" data-tab="inbox" id="postbox-tab-btn-inbox">
                <?= htmlspecialchars(__('ext_postbox.tab_inbox', '📬 Inbound Postbox')) ?> <span id="postbox-tab-inbox-counter" class="postbox-badge-inline" style="display: none;">0</span>
            </button>
            <button type="button" class="postbox-tab-btn" data-tab="outbox" id="postbox-tab-btn-outbox">
                <?= htmlspecialchars(__('ext_postbox.tab_outbox', '📤 Send Documents')) ?>
            </button>
            <?php if ($isPostboxAdmin): ?>
            <button type="button" class="postbox-tab-btn" data-tab="settings" id="postbox-tab-btn-settings">
                <?= htmlspecialchars(__('ext_postbox.tab_settings', '⚙️ Peers & Settings')) ?>
            </button>
            <?php endif; ?>
        </div>

        <!-- Notification Banner -->
        <div id="postbox-alert-banner" class="postbox-alert" style="display: none;"></div>

        <!-- TAB 1: INBOUND INBOX -->
        <div id="postbox-view-inbox" class="postbox-tab-view">
            <div class="postbox-section-intro">
                <p>
                    <?= htmlspecialchars(__('ext_postbox.inbox_intro', 'Review, customize, and ingest documents sent to this wiki. Designate the target category, modify slugs or metadata, and review attached media before committing.')) ?>
                </p>
            </div>

            <div id="postbox-inbox-loading" style="text-align: center; padding: 2rem;">
                <div class="postbox-spinner"></div>
                <p style="color: var(--text-muted); margin-top: 0.5rem;"><?= htmlspecialchars(__('ext_postbox.checking_inbox', 'Checking postbox for incoming packages...')) ?></p>
            </div>

            <div id="postbox-inbox-empty" style="display: none; text-align: center; padding: 3rem 1rem; border: 2px dashed var(--border-color); border-radius: 8px; margin: 1rem 0;">
                <div style="font-size: 2.5rem; margin-bottom: 0.5rem;">📭</div>
                <h4 style="margin: 0 0 0.5rem 0;"><?= htmlspecialchars(__('ext_postbox.empty_title', 'Your Postbox is Empty')) ?></h4>
                <p style="color: var(--text-muted); margin: 0; font-size: 0.9rem;"><?= htmlspecialchars(__('ext_postbox.empty_desc', 'No documents are currently awaiting review.')) ?></p>
            </div>

            <div id="postbox-inbox-container" style="display: none;">
                <!-- Envelopes will be rendered dynamically here -->
            </div>
        </div>

        <!-- TAB 2: OUTBOUND DISPATCH -->
        <div id="postbox-view-outbox" class="postbox-tab-view" style="display: none;">
            <div class="postbox-section-intro">
                <p>
                    <?= htmlspecialchars(__('ext_postbox.outbox_intro', 'Package documents along with their embedded media, images, and metadata, and dispatch them to another wiki in your subwiki group, a tenant peer, or a remote domain.')) ?>
                </p>
            </div>

            <form id="postbox-send-form">
                <!-- Scope Selection -->
                <div class="form-group" style="margin-bottom: 1.25rem;">
                    <label class="form-label" style="font-weight: 600;"><?= htmlspecialchars(__('ext_postbox.transfer_scope', 'Transfer Scope')) ?></label>
                    <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 0.25rem;">
                        <label class="postbox-radio-pill">
                            <input type="radio" name="postbox_mode" value="single" checked>
                            <span><?= htmlspecialchars(__('ext_postbox.scope_single', '📄 Current / Specific Document')) ?></span>
                        </label>
                        <label class="postbox-radio-pill">
                            <input type="radio" name="postbox_mode" value="category">
                            <span><?= htmlspecialchars(__('ext_postbox.scope_category', '📁 Entire Category')) ?></span>
                        </label>
                        <label class="postbox-radio-pill">
                            <input type="radio" name="postbox_mode" value="bulk">
                            <span><?= htmlspecialchars(__('ext_postbox.scope_bulk', '📦 Bulk Selection')) ?></span>
                        </label>
                    </div>
                </div>

                <!-- Mode 1: Single Doc -->
                <div id="postbox-scope-single" class="postbox-scope-box">
                    <div class="form-group">
                        <label class="form-label" for="postbox-single-doc-select"><?= htmlspecialchars(__('ext_postbox.select_doc', 'Select Document')) ?></label>
                        <select id="postbox-single-doc-select" class="form-control">
                            <option value=""><?= htmlspecialchars(__('ext_postbox.choose_doc', '-- Choose a document --')) ?></option>
                        </select>
                    </div>
                </div>

                <!-- Mode 2: Category -->
                <div id="postbox-scope-category" class="postbox-scope-box" style="display: none;">
                    <div class="form-group">
                        <label class="form-label" for="postbox-category-select"><?= htmlspecialchars(__('ext_postbox.select_category', 'Select Category to Transfer')) ?></label>
                        <select id="postbox-category-select" class="form-control">
                            <option value=""><?= htmlspecialchars(__('ext_postbox.choose_category', '-- Choose a category --')) ?></option>
                        </select>
                        <div id="postbox-category-info-notice" style="display: none; margin-top: 0.5rem; font-size: 0.85rem; color: var(--text-muted);"></div>
                    </div>
                </div>

                <!-- Mode 3: Bulk Selection -->
                <div id="postbox-scope-bulk" class="postbox-scope-box" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; flex-wrap: wrap; gap: 0.5rem;">
                        <label class="form-label" style="margin: 0;"><?= htmlspecialchars(__('ext_postbox.select_docs_transfer', 'Select Documents to Transfer')) ?></label>
                        <div class="postbox-bulk-toolbar" style="display: flex; align-items: center; gap: 0.4rem;">
                            <button type="button" class="btn btn-outline btn-sm" id="postbox-bulk-select-all" style="padding: 0.2rem 0.6rem; font-size: 0.75rem;"><?= htmlspecialchars(__('ext_postbox.select_all', 'Select All')) ?></button>
                            <button type="button" class="btn btn-outline btn-sm" id="postbox-bulk-deselect-all" style="padding: 0.2rem 0.6rem; font-size: 0.75rem;"><?= htmlspecialchars(__('ext_postbox.clear_all', 'Clear All')) ?></button>
                            <span id="postbox-bulk-count" class="postbox-badge-inline" style="font-size: 0.75rem; background: var(--bg-tertiary); color: var(--text-primary); border: 1px solid var(--border-color);"><?= htmlspecialchars(__('ext_postbox.zero_selected', '0 selected')) ?></span>
                        </div>
                    </div>
                    <div id="postbox-bulk-list" class="postbox-checklist-container">
                        <!-- Populated dynamically -->
                    </div>
                </div>

                <!-- Destination Selection -->
                <div class="form-group" style="margin-top: 1.5rem;">
                    <label class="form-label" for="postbox-destination-select" style="font-weight: 600;"><?= htmlspecialchars(__('ext_postbox.recipient_dest', 'Recipient Destination')) ?></label>
                    <select id="postbox-destination-select" class="form-control" required>
                        <option value=""><?= htmlspecialchars(__('ext_postbox.select_dest_wiki', '-- Select Destination Wiki --')) ?></option>
                        <optgroup label="<?= htmlspecialchars(__('ext_postbox.optgroup_local', 'Local Subwikis & Group')) ?>" id="postbox-optgroup-local"></optgroup>
                        <optgroup label="<?= htmlspecialchars(__('ext_postbox.optgroup_remote', 'Saved Domain Peers')) ?>" id="postbox-optgroup-remote"></optgroup>
                        <optgroup label="<?= htmlspecialchars(__('ext_postbox.optgroup_direct', 'Direct Connection')) ?>">
                            <option value="custom"><?= htmlspecialchars(__('ext_postbox.custom_remote_option', '🌐 Custom Remote Wiki URL & Token...')) ?></option>
                        </optgroup>
                    </select>
                </div>

                <!-- Custom Remote Endpoint Details -->
                <div id="postbox-custom-dest-box" style="display: none; margin-top: 1rem; padding: 1rem; background: var(--bg-tertiary); border-radius: 6px; border: 1px solid var(--border-color);">
                    <div class="form-group" style="margin-bottom: 0.75rem;">
                        <label class="form-label" for="postbox-custom-url"><?= htmlspecialchars(__('ext_postbox.peer_base_url', 'Peer Wiki Base URL')) ?></label>
                        <input type="url" id="postbox-custom-url" class="form-control" placeholder="https://example.com/wiki/">
                        <small style="color: var(--text-muted);"><?= htmlspecialchars(__('ext_postbox.peer_base_url_help', 'The root web address of the target Standalone Qwiki.')) ?></small>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="postbox-custom-token"><?= htmlspecialchars(__('ext_postbox.postbox_token_label', 'Postbox Token')) ?></label>
                        <input type="text" id="postbox-custom-token" class="form-control" placeholder="<?= htmlspecialchars(__('ext_postbox.recipient_token_placeholder', "Recipient's 32-character token")) ?>">
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem; border-top: 1px solid var(--border-color); padding-top: 1rem;">
                    <button type="button" class="btn btn-outline" data-close="modal-postbox"><?= htmlspecialchars(__('common.cancel', 'Cancel')) ?></button>
                    <button type="submit" id="postbox-send-btn" class="btn btn-primary" style="display: flex; align-items: center; gap: 0.5rem;">
                        <span>🚀</span> <?= htmlspecialchars(__('ext_postbox.package_send_btn', 'Package & Send')) ?>
                    </button>
                </div>
            </form>
        </div>

        <?php if ($isPostboxAdmin): ?>
        <!-- TAB 3: PEERS & SETTINGS -->
        <div id="postbox-view-settings" class="postbox-tab-view" style="display: none;">
            <div class="postbox-section-intro">
                <p>
                    <?= htmlspecialchars(__('ext_postbox.settings_intro', "Configure this wiki's postbox token for receiving documents, or save frequently used peer wikis on this domain or remote servers.")) ?>
                </p>
            </div>

            <!-- Token Section -->
            <div class="postbox-card">
                <h4 style="margin: 0 0 0.5rem 0; display: flex; align-items: center; gap: 0.5rem;">
                    <span>🔑</span> <?= htmlspecialchars(__('ext_postbox.my_token_title', 'My Receiving Postbox Token')) ?>
                </h4>
                <p style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: 0.75rem;">
                    <?= htmlspecialchars(__('ext_postbox.my_token_desc', 'Other wikis must provide this token to transfer documents into your postbox inbox.')) ?>
                </p>
                <div style="display: flex; gap: 0.5rem; align-items: center;">
                    <input type="text" id="postbox-my-token-field" class="form-control" readonly value="<?= htmlspecialchars($postboxToken) ?>" style="font-family: monospace; font-size: 0.9rem; max-width: 400px; background: var(--bg-tertiary);">
                    <button type="button" id="postbox-copy-token-btn" class="btn btn-outline btn-sm"><?= htmlspecialchars(__('ext_postbox.copy_token_btn', '📋 Copy Token')) ?></button>
                    <button type="button" id="postbox-regen-token-btn" class="btn btn-outline btn-sm" style="color: #ef4444;"><?= htmlspecialchars(__('ext_postbox.regen_token_btn', '🔄 Regenerate')) ?></button>
                </div>
                <div style="margin-top: 0.75rem; font-size: 0.8rem; color: var(--text-muted);">
                    <?= htmlspecialchars(__('ext_postbox.webhook_endpoint_label', 'Webhook Ingestion Endpoint:')) ?> <code><?= htmlspecialchars($endpointUrl) ?></code>
                </div>
            </div>

            <!-- Saved Peers Section -->
            <div class="postbox-card" style="margin-top: 1.5rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                    <h4 style="margin: 0; display: flex; align-items: center; gap: 0.5rem;">
                        <span>🌐</span> <?= htmlspecialchars(__('ext_postbox.saved_peers_title', 'Saved Peer Wikis')) ?>
                    </h4>
                    <button type="button" id="postbox-add-peer-btn" class="btn btn-outline btn-sm"><?= htmlspecialchars(__('ext_postbox.add_peer_btn', '+ Add Peer')) ?></button>
                </div>

                <div id="postbox-peers-list">
                    <p id="postbox-no-peers" style="color: var(--text-muted); font-size: 0.9rem; margin: 0;">
                        <?= htmlspecialchars(__('ext_postbox.no_peers_desc', 'No remote peer wikis saved yet. Local subwikis are automatically discovered without needing configuration here.')) ?>
                    </p>
                    <div id="postbox-peers-table-wrap" style="display: none;">
                        <table class="postbox-table" style="width: 100%; border-collapse: collapse; font-size: 0.9rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid var(--border-color); text-align: left;">
                                    <th style="padding: 0.5rem;"><?= htmlspecialchars(__('ext_postbox.col_name', 'Name')) ?></th>
                                    <th style="padding: 0.5rem;"><?= htmlspecialchars(__('ext_postbox.col_endpoint', 'Endpoint URL')) ?></th>
                                    <th style="padding: 0.5rem;"><?= htmlspecialchars(__('ext_postbox.col_token', 'Token')) ?></th>
                                    <th style="padding: 0.5rem; text-align: right;"><?= htmlspecialchars(__('ext_postbox.col_action', 'Action')) ?></th>
                                </tr>
                            </thead>
                            <tbody id="postbox-peers-tbody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Add Peer Form (hidden by default) -->
                <form id="postbox-new-peer-form" style="display: none; margin-top: 1rem; padding: 1rem; background: var(--bg-tertiary); border-radius: 6px; border: 1px solid var(--border-color);">
                    <h5 style="margin: 0 0 0.75rem 0;"><?= htmlspecialchars(__('ext_postbox.add_saved_peer_heading', 'Add Saved Peer Wiki')) ?></h5>
                    <div style="display: grid; grid-template-columns: 1fr 2fr 1.5fr auto; gap: 0.5rem; align-items: end;">
                        <div>
                            <label class="form-label" style="font-size: 0.8rem;"><?= htmlspecialchars(__('ext_postbox.peer_name_label', 'Peer Name')) ?></label>
                            <input type="text" id="postbox-new-peer-name" class="form-control" placeholder="<?= htmlspecialchars(__('ext_postbox.peer_name_placeholder', 'Marketing Wiki')) ?>" required>
                        </div>
                        <div>
                            <label class="form-label" style="font-size: 0.8rem;"><?= htmlspecialchars(__('ext_postbox.base_url_label', 'Base URL')) ?></label>
                            <input type="url" id="postbox-new-peer-url" class="form-control" placeholder="https://example.com/wiki/" required>
                        </div>
                        <div>
                            <label class="form-label" style="font-size: 0.8rem;"><?= htmlspecialchars(__('ext_postbox.postbox_token_label', 'Postbox Token')) ?></label>
                            <input type="text" id="postbox-new-peer-token" class="form-control" placeholder="<?= htmlspecialchars(__('ext_postbox.col_token', 'Token')) ?>" required>
                        </div>
                        <div style="display: flex; gap: 0.25rem;">
                            <button type="submit" class="btn btn-primary btn-sm"><?= htmlspecialchars(__('common.save', 'Save')) ?></button>
                            <button type="button" id="postbox-cancel-peer-btn" class="btn btn-outline btn-sm"><?= htmlspecialchars(__('common.cancel', 'Cancel')) ?></button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Desktop CLI & Tools Section -->
            <div class="postbox-card" style="margin-top: 1.5rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem; flex-wrap: wrap; gap: 0.5rem;">
                    <h4 style="margin: 0; display: flex; align-items: center; gap: 0.5rem;">
                        <span>🖥️</span> <?= htmlspecialchars(__('ext_postbox.cli_tools_title', 'Desktop CLI & OS Context Menu Tools')) ?>
                    </h4>
                    <a href="api/admin.php?action=ext_postbox_download_cli" class="btn btn-primary btn-sm" id="postbox-download-cli-btn" style="text-decoration: none; display: inline-flex; align-items: center; gap: 0.4rem;">
                        <span>📥</span> <?= htmlspecialchars(__('ext_postbox.download_cli_btn', 'Download Desktop Tools Bundle (ZIP)')) ?>
                    </a>
                </div>
                <p style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: 0.75rem;">
                    <?= htmlspecialchars(__('ext_postbox.cli_tools_desc', "Send single documents or entire folders from your computer (Linux, Windows, macOS) directly into this wiki's postbox inbox.")) ?>
                </p>
                <div style="background: var(--bg-tertiary); padding: 0.75rem 1rem; border-radius: 6px; font-family: monospace; font-size: 0.85rem; border: 1px solid var(--border-color); overflow-x: auto;">
                    <span style="color: var(--text-muted);"># Send a single file:</span><br>
                    python3 qwiki-postbox.py send document.md<br><br>
                    <span style="color: var(--text-muted);"># Send an entire folder with category hint:</span><br>
                    python3 qwiki-postbox.py send my-project-docs/ --category "Project Specs"
                </div>
                <div style="margin-top: 0.75rem; font-size: 0.8rem; color: var(--text-muted);">
                    <?= __('ext_postbox.cli_bundle_includes_html', 'Bundle includes <strong>Nautilus/Nemo</strong> (Linux), <strong>Send To</strong> (Windows), and <strong>Finder Quick Action</strong> (macOS) right-click scripts.') ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- INGESTION DIALOG MODAL (Submodal for reviewing/editing doc before commit) -->
<div class="modal-overlay" id="modal-postbox-ingest" style="z-index: 1070; display: none;">
    <div class="modal-card" style="max-width: 650px; width: 95%;">
        <div class="modal-header">
            <h3 style="margin: 0; display: flex; align-items: center; gap: 0.5rem;">
                <span>📥</span> <?= htmlspecialchars(__('ext_postbox.ingest_modal_title', 'Review & Ingest Document')) ?>
            </h3>
            <button class="modal-close" data-close="modal-postbox-ingest" aria-label="<?= htmlspecialchars(__('common.close', 'Close')) ?>">&times;</button>
        </div>
        <form id="postbox-ingest-form">
            <input type="hidden" id="postbox-ingest-batch-id" name="batch_id">
            <input type="hidden" id="postbox-ingest-doc-index" name="doc_index">

            <!-- Category Hint Notice if present -->
            <div id="postbox-category-hint-notice" style="display: none; padding: 0.5rem 0.75rem; background: rgba(59, 130, 246, 0.08); border-left: 3px solid #3b82f6; border-radius: 4px; font-size: 0.85rem; margin-bottom: 0.75rem;">
                <span><?= htmlspecialchars(__('ext_postbox.sender_suggested_cat', '💡 Sender suggested category:')) ?> <strong id="postbox-category-hint-name"></strong></span>
                <button type="button" id="postbox-apply-category-hint-btn" class="btn btn-outline btn-sm" style="margin-left: 0.5rem; padding: 0.1rem 0.4rem; font-size: 0.75rem;"><?= htmlspecialchars(__('ext_postbox.use_this_btn', 'Use This')) ?></button>
            </div>

            <!-- Target Category Selection -->
            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="postbox-ingest-category" style="font-weight: 600;"><?= htmlspecialchars(__('ext_postbox.dest_category_label', 'Destination Category *')) ?></label>
                <div style="display: flex; gap: 0.5rem;">
                    <select id="postbox-ingest-category" name="target_book_id" class="form-control" required style="flex: 1;">
                        <option value=""><?= htmlspecialchars(__('ext_postbox.choose_category_short', '-- Choose Category --')) ?></option>
                    </select>
                    <button type="button" id="postbox-toggle-new-category-btn" class="btn btn-outline btn-sm" title="<?= htmlspecialchars(__('ext_postbox.create_new_category_title', 'Create New Category')) ?>"><?= htmlspecialchars(__('ext_postbox.new_category_btn', '+ New')) ?></button>
                </div>
            </div>

            <!-- Optional New Category Input -->
            <div id="postbox-new-category-wrap" class="form-group" style="display: none; margin-bottom: 1rem; padding: 0.75rem; background: var(--bg-tertiary); border-radius: 6px;">
                <label class="form-label" for="postbox-new-category-title" style="font-size: 0.85rem;"><?= htmlspecialchars(__('ext_postbox.new_category_title_label', 'New Category Title')) ?></label>
                <input type="text" id="postbox-new-category-title" name="new_category_title" class="form-control" placeholder="<?= htmlspecialchars(__('ext_postbox.new_category_placeholder', 'e.g. Shared Guides')) ?>">
            </div>

            <!-- Document Title -->
            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="postbox-ingest-title" style="font-weight: 600;"><?= htmlspecialchars(__('ext_postbox.doc_title_label', 'Document Title *')) ?></label>
                <input type="text" id="postbox-ingest-title" name="title" class="form-control" required>
            </div>

            <!-- Document Slug -->
            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="postbox-ingest-slug" style="font-weight: 600;"><?= htmlspecialchars(__('ext_postbox.doc_slug_label', 'Document Slug (URL Identifier) *')) ?></label>
                <input type="text" id="postbox-ingest-slug" name="slug" class="form-control" required pattern="[a-zA-Z0-9\-_]+">
                <small style="color: var(--text-muted); font-size: 0.8rem;"><?= htmlspecialchars(__('ext_postbox.doc_slug_help', 'If a conflict exists in the destination category, a unique suffix will be appended automatically.')) ?></small>
            </div>

            <!-- Document Type & Theme in 2 Columns -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="postbox-ingest-type"><?= htmlspecialchars(__('ext_postbox.doc_type_label', 'Document Type')) ?></label>
                    <select id="postbox-ingest-type" name="type" class="form-control">
                        <option value="markdown"><?= htmlspecialchars(__('ext_postbox.type_markdown', 'Markdown (.md)')) ?></option>
                        <option value="html"><?= htmlspecialchars(__('ext_postbox.type_html', 'HTML Page (.html)')) ?></option>
                        <option value="pdf"><?= htmlspecialchars(__('ext_postbox.type_pdf', 'PDF Document (.pdf)')) ?></option>
                        <option value="form"><?= htmlspecialchars(__('ext_postbox.type_form', 'Interactive Form (.form.json)')) ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="postbox-ingest-theme"><?= htmlspecialchars(__('ext_postbox.doc_theme_label', 'Document Theme (Optional)')) ?></label>
                    <input type="text" id="postbox-ingest-theme" name="theme" class="form-control" placeholder="<?= htmlspecialchars(__('ext_postbox.inherit_cat_theme', 'Inherit Category Theme')) ?>">
                </div>
            </div>

            <!-- Description -->
            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="postbox-ingest-desc"><?= htmlspecialchars(__('ext_postbox.short_desc_label', 'Short Description')) ?></label>
                <textarea id="postbox-ingest-desc" name="description" class="form-control" style="min-height: 60px;"></textarea>
            </div>

            <?php if ($isPostboxAdmin): ?>
            <!-- Protected / Read-Only Checkbox -->
            <div class="form-group" style="margin-bottom: 1.25rem;">
                <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" id="postbox-ingest-readonly" name="readOnly" value="1">
                    <span><?= __('ext_postbox.protect_doc_html', '<strong>Protect Document</strong> (Mark as Read-Only / locked against non-admin edits)') ?></span>
                </label>
            </div>
            <?php endif; ?>

            <!-- Assets Notice -->
            <div id="postbox-ingest-assets-notice" style="display: none; padding: 0.6rem 0.8rem; background: rgba(59, 130, 246, 0.08); border-left: 3px solid #3b82f6; border-radius: 4px; font-size: 0.85rem; margin-bottom: 1.25rem;">
                <span id="postbox-ingest-assets-text"><?= __('ext_postbox.assets_notice_html', 'Attached media will be extracted into <code>uploads/images/</code> and internal links will be remapped.') ?></span>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; border-top: 1px solid var(--border-color); padding-top: 1rem;">
                <button type="button" class="btn btn-outline" data-close="modal-postbox-ingest"><?= htmlspecialchars(__('common.cancel', 'Cancel')) ?></button>
                <button type="submit" id="postbox-commit-ingest-btn" class="btn btn-primary" style="display: flex; align-items: center; gap: 0.5rem;">
                    <span>📥</span> <?= htmlspecialchars(__('ext_postbox.accept_ingest_btn', 'Accept & Ingest Document')) ?>
                </button>
            </div>
        </form>
    </div>
</div>
