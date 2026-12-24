<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/api.php';

requireMethod('POST');
requireCsrf();
if (!isAdmin()) {
    jsonResponse(['success' => false, 'message' => 'Please log in as admin.'], 401);
}

// When the body exceeds post_max_size PHP silently drops $_POST and $_FILES.
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    jsonResponse([
        'success' => false,
        'message' => 'The upload is larger than the server allows (post_max_size = ' . ini_get('post_max_size') . '). Increase post_max_size and upload_max_filesize in php.ini to 64M and restart Apache.',
    ], 413);
}

$title = cleanLine($_POST['title'] ?? '');
$author = cleanLine($_POST['author'] ?? '');
$subject = cleanLine($_POST['subject'] ?? '');
$description = cleanMultiline($_POST['description'] ?? '');
$level = (string)($_POST['educational_level'] ?? '');
$className = (string)($_POST['class_name'] ?? '');
$resourceType = (string)($_POST['resource_type'] ?? '');

$errors = [];
if ($title === '') {
    $errors['title'] = 'Enter the resource title.';
} elseif (mb_strlen($title) > 255) {
    $errors['title'] = 'The title must be 255 characters or fewer.';
}
if ($author === '') {
    $errors['author'] = 'Enter the author name.';
} elseif (mb_strlen($author) > 180) {
    $errors['author'] = 'The author name must be 180 characters or fewer.';
}
if ($subject === '') {
    $errors['subject'] = 'Enter the subject.';
} elseif (mb_strlen($subject) > 120) {
    $errors['subject'] = 'The subject must be 120 characters or fewer.';
}
if (mb_strlen($description) > 2000) {
    $errors['description'] = 'The description must be 2,000 characters or fewer.';
}
if (!isset(EDUCATION_LEVELS[$level])) {
    $errors['educational_level'] = 'Select a valid educational level.';
} elseif (!in_array($className, EDUCATION_LEVELS[$level], true)) {
    $errors['class_name'] = 'Select a class that belongs to the chosen level.';
}
if (!in_array($resourceType, RESOURCE_TYPES, true)) {
    $errors['resource_type'] = 'Select a valid resource type.';
}

$file = $_FILES['resource_file'] ?? null;
$extension = '';
if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    $errors['resource_file'] = 'Choose a file to upload.';
} elseif ((int)$file['error'] !== UPLOAD_ERR_OK) {
    $errors['resource_file'] = uploadErrorMessage((int)$file['error']);
} else {
    $originalName = mb_substr(cleanLine(basename(str_replace('\\', '/', (string)$file['name']))), 0, 255);
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $size = (int)$file['size'];

    if (!isset(ALLOWED_EXTENSIONS[$extension])) {
        $errors['resource_file'] = 'Unsupported format. Upload a PDF, DOC, DOCX or PPTX file.';
    } elseif ($size <= 0) {
        $errors['resource_file'] = 'The selected file is empty.';
    } elseif ($size > MAX_UPLOAD_BYTES) {
        $errors['resource_file'] = 'The file is larger than the ' . formatBytes(MAX_UPLOAD_BYTES) . ' limit.';
    } elseif (!is_uploaded_file((string)$file['tmp_name']) || !validateFileSignature((string)$file['tmp_name'], $extension)) {
        $errors['resource_file'] = 'The file content does not match its ' . strtoupper($extension) . ' format or it is damaged.';
    }
}

$cover = $_FILES['cover_image'] ?? null;
$hasCover = false;
$coverType = 0;
if (is_array($cover) && (int)($cover['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    if ((int)$cover['error'] !== UPLOAD_ERR_OK) {
        $errors['cover_image'] = uploadErrorMessage((int)$cover['error']);
    } elseif ((int)$cover['size'] > COVER_MAX_BYTES) {
        $errors['cover_image'] = 'The cover image must be ' . formatBytes(COVER_MAX_BYTES) . ' or smaller.';
    } else {
        $info = is_uploaded_file((string)$cover['tmp_name']) ? @getimagesize((string)$cover['tmp_name']) : false;
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $errors['cover_image'] = 'The cover must be a JPG, PNG or WebP image.';
        } elseif ($info[0] * $info[1] > 25000000) {
            $errors['cover_image'] = 'The cover image dimensions are too large.';
        } else {
            $hasCover = true;
            $coverType = (int)$info[2];
        }
    }
}

if ($errors) {
    jsonResponse([
        'success' => false,
        'message' => reset($errors),
        'errors' => $errors,
    ], 422);
}

if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
    throw new RuntimeException('The upload folder could not be created. Check folder permissions.');
}
if (!is_writable(UPLOAD_DIR)) {
    throw new RuntimeException('The upload folder is not writable. Check folder permissions on uploads/resources.');
}

$pdo = getDatabaseConnection();
ensureSchema($pdo);

if ($hasCover && !is_dir(COVER_DIR) && !mkdir(COVER_DIR, 0755, true) && !is_dir(COVER_DIR)) {
    throw new RuntimeException('The cover folder could not be created. Check folder permissions.');
}

$storedName = bin2hex(random_bytes(16)) . '.' . $extension;
$destination = UPLOAD_DIR . '/' . $storedName;

if (!move_uploaded_file((string)$file['tmp_name'], $destination)) {
    throw new RuntimeException('The file could not be saved on the server. Please try again.');
}
@chmod($destination, 0644);

$coverName = null;
try {
    if ($hasCover) {
        $coverName = storeCoverImage((string)$cover['tmp_name'], $coverType, COVER_DIR);
    }
    $statement = $pdo->prepare(
        'INSERT INTO educational_resources
            (title, author, description, educational_level, class_name, subject, resource_type,
             original_filename, stored_filename, cover_filename, file_extension, mime_type, file_size, upload_date)
         VALUES
            (:title, :author, :description, :level, :class_name, :subject, :resource_type,
             :original_filename, :stored_filename, :cover_filename, :file_extension, :mime_type, :file_size, :upload_date)'
    );
    $statement->execute([
        'title' => $title,
        'author' => $author,
        'description' => $description !== '' ? $description : null,
        'level' => $level,
        'class_name' => $className,
        'subject' => $subject,
        'resource_type' => $resourceType,
        'original_filename' => $originalName,
        'stored_filename' => $storedName,
        'cover_filename' => $coverName,
        'file_extension' => $extension,
        'mime_type' => ALLOWED_EXTENSIONS[$extension],
        'file_size' => (int)$file['size'],
        'upload_date' => date('Y-m-d'),
    ]);
    $id = (int)$pdo->lastInsertId();
} catch (Throwable $exception) {
    @unlink($destination); // never leave orphan files without a database record
    if ($coverName) {
        @unlink(COVER_DIR . '/' . $coverName);
    }
    throw $exception;
}

$row = $pdo->prepare('SELECT * FROM educational_resources WHERE id = :id');
$row->execute(['id' => $id]);

jsonResponse([
    'success' => true,
    'message' => 'Resource uploaded successfully.',
    'resource' => presentResource($row->fetch()),
], 201);
