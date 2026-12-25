<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/bootstrap.php';
if (!isAdmin()) {
    header('Location: index.php');
    exit;
}

$pageTitle = 'Digital Library | ' . APP_NAME;
$pageDescription = 'ElimuHub Digital Library: upload, organize and manage educational resources.';
$csrfToken = createCsrfToken();
$maxSizeLabel = formatBytes(MAX_UPLOAD_BYTES);
$acceptAttr = '.' . implode(',.', array_keys(ALLOWED_EXTENSIONS));

require __DIR__ . '/includes/header.php';
?>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="admin.php" aria-label="ElimuHub home">
            <span class="brand-mark"><i class="fa-solid fa-book-open"></i></span>
            <span><strong>ElimuHub</strong><small>Soma • Jifunze • Fanya Vizuri</small></span>
        </a>
        <div class="sidebar-label">WORKSPACE</div>
        <a class="nav-link active" href="#library"><i class="fa-solid fa-book"></i> Digital Library</a>
        <a class="nav-link" href="#upload"><i class="fa-solid fa-cloud-arrow-up"></i> Upload resources</a>
        <a class="nav-link" href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        <div class="sidebar-bottom">
            <div class="help-card">
                <span class="help-icon"><i class="fa-regular fa-circle-question"></i></span>
                <strong>Need help?</strong>
                <p>Manage learning resources in one place.</p>
            </div>
            <div class="profile-row">
                <div class="avatar">A</div>
                <span><strong>Administrator</strong><small>Library manager</small></span>
                <i class="fa-solid fa-ellipsis ms-auto"></i>
            </div>
        </div>
    </aside>

    <main class="main-content">
        <header class="topbar">
            <button class="mobile-menu" id="menuToggle" aria-label="Open navigation"><i class="fa-solid fa-bars"></i></button>
            <div class="breadcrumb-text">Workspace <i class="fa-solid fa-chevron-right"></i> <strong>Digital Library</strong></div>
            <div class="topbar-right"><span class="status-dot"></span><span>Library workspace</span><div class="top-avatar">A</div></div>
        </header>

        <div class="page-wrap">
            <section class="page-heading">
                <div>
                    <div class="eyebrow">ELIMUHUB WORKSPACE</div>
                    <h1>Digital Library</h1>
                    <p>Upload, organize and manage educational resources.</p>
                </div>
                <div class="heading-actions"><span class="secure-label"><i class="fa-solid fa-shield-halved"></i> Admin workspace</span></div>
            </section>

            <section class="stats-grid" aria-label="Library summary">
                <article class="stat-card">
                    <div class="stat-icon blue"><i class="fa-solid fa-book"></i></div>
                    <div><span class="stat-label">Total resources</span><strong id="resourceCount">—</strong><small>In your digital library</small></div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon purple"><i class="fa-solid fa-hard-drive"></i></div>
                    <div><span class="stat-label">Storage used</span><strong id="storageUsed">—</strong><small>Across all resources</small></div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon orange"><i class="fa-solid fa-layer-group"></i></div>
                    <div><span class="stat-label">Subjects covered</span><strong id="subjectCount">—</strong><small>Distinct subjects</small></div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon green"><i class="fa-solid fa-cloud-arrow-up"></i></div>
                    <div><span class="stat-label">Maximum file size</span><strong><?= escapeHtml($maxSizeLabel) ?></strong><small><?= escapeHtml(strtoupper(implode(', ', array_keys(ALLOWED_EXTENSIONS)))) ?></small></div>
                </article>
            </section>

            <section class="panel upload-panel" id="upload">
                <div class="section-heading">
                    <div><span class="step-tag">01</span><h2>Upload a resource</h2><p>Add a book, document or learning material to your library.</p></div>
                    <span class="required-note"><span class="required-star">*</span> Required fields</span>
                </div>
                <form id="resourceForm" novalidate autocomplete="off"
                      data-max-bytes="<?= (int)MAX_UPLOAD_BYTES ?>"
                      data-classes="<?= escapeHtml(json_encode(EDUCATION_LEVELS, JSON_UNESCAPED_UNICODE)) ?>">
                    <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                    <div class="upload-layout">
                        <div class="dropzone" id="dropzone" tabindex="0" role="button" aria-label="Choose a resource file">
                            <input type="file" id="resourceFile" name="resource_file" accept="<?= escapeHtml($acceptAttr) ?>" hidden>
                            <div class="upload-cloud"><i class="fa-solid fa-cloud-arrow-up"></i></div>
                            <h3>Drag and drop your file here</h3>
                            <p>or <button class="browse-button" type="button" id="browseButton">browse files</button> from your device</p>
                            <div class="format-pills">
                                <?php foreach (array_keys(ALLOWED_EXTENSIONS) as $ext): ?><span><?= escapeHtml(strtoupper($ext)) ?></span><?php endforeach; ?>
                            </div>
                            <small>Maximum file size: <?= escapeHtml($maxSizeLabel) ?></small>
                        </div>
                        <div class="file-preview" id="filePreview" hidden>
                            <div class="file-icon" id="fileIcon"><i class="fa-solid fa-file-lines"></i></div>
                            <div class="file-details"><strong id="fileName">Selected file</strong><span id="fileMeta">—</span></div>
                            <button type="button" class="icon-button remove-file" id="removeFile" aria-label="Remove selected file"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    </div>


                    <div class="cover-row">
                        <div class="cover-thumb" id="coverThumb" aria-hidden="true"><i class="fa-regular fa-image"></i></div>
                        <div class="cover-info">
                            <label class="form-label" for="coverFile">Cover image <small>(optional)</small></label>
                            <input class="form-control" type="file" id="coverFile" name="cover_image" accept="image/jpeg,image/png,image/webp">
                            <div class="cover-hint" id="coverHint">Created automatically from the first page of PDFs. For DOC, DOCX and PPTX you can upload your own (JPG, PNG or WebP, max 5 MB).</div>
                        </div>
                    </div>

                    <div class="form-section-title"><i class="fa-regular fa-rectangle-list"></i> Resource information</div>
                    <div class="row g-3">
                        <div class="col-lg-6"><label class="form-label" for="title">Book / resource title <span>*</span></label><input class="form-control" id="title" name="title" maxlength="255" placeholder="e.g. Introduction to Biology" required></div>
                        <div class="col-lg-6"><label class="form-label" for="author">Author <span>*</span></label><input class="form-control" id="author" name="author" maxlength="180" placeholder="Enter author name" required></div>
                        <div class="col-12"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="3" maxlength="2000" placeholder="Briefly describe this learning resource..."></textarea></div>
                        <div class="col-md-6 col-lg-3">
                            <label class="form-label" for="level">Educational level <span>*</span></label>
                            <select class="form-select" id="level" name="educational_level" required>
                                <option value="">Select level</option>
                                <?php foreach (array_keys(EDUCATION_LEVELS) as $lvl): ?><option value="<?= escapeHtml($lvl) ?>"><?= escapeHtml($lvl) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 col-lg-3"><label class="form-label" for="className">Class <span>*</span></label><select class="form-select" id="className" name="class_name" required disabled><option value="">Select educational level first</option></select></div>
                        <div class="col-md-6 col-lg-3"><label class="form-label" for="subject">Subject <span>*</span></label><input class="form-control" id="subject" name="subject" maxlength="120" placeholder="e.g. Mathematics" required></div>
                        <div class="col-md-6 col-lg-3">
                            <label class="form-label" for="resourceType">Resource type <span>*</span></label>
                            <select class="form-select" id="resourceType" name="resource_type" required>
                                <option value="">Select resource type</option>
                                <?php foreach (RESOURCE_TYPES as $t): ?><option value="<?= escapeHtml($t) ?>"><?= escapeHtml($t) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="upload-footer">
                        <div class="upload-progress-wrap" id="progressWrap" hidden><div class="progress-label"><span id="progressLabel">Uploading resource...</span><strong id="progressValue">0%</strong></div><div class="progress" role="progressbar" aria-label="Upload progress"><div class="progress-bar" id="progressBar" style="width:0%"></div></div></div>
                        <div class="form-feedback" id="formFeedback" role="status" aria-live="polite"></div>
                        <button class="btn btn-primary upload-button" type="submit" id="uploadButton"><i class="fa-solid fa-cloud-arrow-up"></i> <span>Upload resource</span></button>
                    </div>
                </form>
            </section>

            <section class="panel library-panel" id="library">
                <div class="library-heading">
                    <div class="section-heading mb-0"><div><span class="step-tag">02</span><h2>Uploaded resources</h2><p>Browse and manage the materials in your digital library.</p></div></div>
                    <div class="library-count"><strong id="visibleCount">0</strong><span>resources found</span></div>
                </div>
                <div class="filters-row">
                    <div class="search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="search" id="searchInput" placeholder="Search by title, author or subject..." aria-label="Search resources"></div>
                    <select class="form-select filter-select" id="levelFilter" aria-label="Filter by educational level"><option value="">All levels</option><?php foreach (array_keys(EDUCATION_LEVELS) as $lvl): ?><option value="<?= escapeHtml($lvl) ?>"><?= escapeHtml($lvl) ?></option><?php endforeach; ?></select>
                    <select class="form-select filter-select" id="subjectFilter" aria-label="Filter by subject"><option value="">All subjects</option></select>
                    <select class="form-select filter-select" id="typeFilter" aria-label="Filter by resource type"><option value="">All types</option><?php foreach (RESOURCE_TYPES as $t): ?><option value="<?= escapeHtml($t) ?>"><?= escapeHtml($t) ?></option><?php endforeach; ?></select>
                </div>

                <div class="empty-state" id="emptyState" hidden>
                    <div class="empty-illustration" id="stateIcon"><i class="fa-solid fa-book-open-reader"></i></div>
                    <h3 id="stateTitle">Your library is empty</h3>
                    <p id="stateText">Upload your first resource and it will appear here.</p>
                    <button type="button" class="btn btn-outline-primary" id="stateAction"><i class="fa-solid fa-plus"></i> <span>Add a resource</span></button>
                </div>
                <div class="resource-grid" id="resourceGrid" aria-live="polite"></div>
                <nav class="pager" id="pager" aria-label="Resource pages" hidden></nav>
            </section>
            <footer class="page-footer"><span>© <?= date('Y') ?> ElimuHub. All rights reserved.</span><span>Digital learning, made accessible.</span></footer>
        </div>
    </main>
</div>

<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body text-center">
                <div class="modal-icon"><i class="fa-regular fa-trash-can"></i></div>
                <h5 id="deleteModalLabel">Delete this resource?</h5>
                <p><strong id="deleteTitle"></strong> and its file will be permanently removed from the library. This cannot be undone.</p>
                <div class="modal-actions">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDelete">Delete</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div class="toast align-items-center border-0" id="appToast" role="status" aria-live="polite" aria-atomic="true">
        <div class="d-flex"><div class="toast-body" id="toastMessage"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
