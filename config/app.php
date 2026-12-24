<?php
declare(strict_types=1);

const APP_NAME = 'ElimuHub';
const MAX_UPLOAD_BYTES = 52428800; // 50 MB
const UPLOAD_DIR = __DIR__ . '/../uploads/resources';
const RESOURCES_PER_PAGE = 12;

const EDUCATION_LEVELS = [
    'Primary' => ['Standard I', 'Standard II', 'Standard III', 'Standard IV', 'Standard V', 'Standard VI', 'Standard VII'],
    'O-Level' => ['Form I', 'Form II', 'Form III', 'Form IV'],
    'A-Level' => ['Form V', 'Form VI'],
];

const RESOURCE_TYPES = ['Notes', 'Textbooks', 'Past Papers', 'Revision Materials'];

const ALLOWED_EXTENSIONS = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
];

const COVER_DIR = __DIR__ . '/../uploads/covers';
const COVER_MAX_BYTES = 5242880; // 5 MB

// Admin login. Change the password before going online.
const ADMIN_USERNAME = 'admin';
const ADMIN_PASSWORD = 'admin';
