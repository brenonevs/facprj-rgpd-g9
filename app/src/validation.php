<?php
declare(strict_types=1);

const APPLICATION_FIELDS = [
    'first_name' => 100,
    'last_name' => 100,
    'birth_place' => 150,
    'education_level' => 150,
    'postal_address' => 2000,
    'email' => 254,
    'social_security_number' => 32,
    'phone_number' => 32,
];

function validate_application(array $input): array
{
    $data = [];
    $errors = [];
    foreach (APPLICATION_FIELDS as $field => $limit) {
        $raw = $input[$field] ?? '';
        if (!is_string($raw)) {
            $errors[$field] = 'Invalid value.';
            $data[$field] = '';
            continue;
        }
        $data[$field] = trim($raw);
        if (mb_strlen($data[$field], 'UTF-8') > $limit || !mb_check_encoding($data[$field], 'UTF-8')) {
            $errors[$field] = 'Value is too long or contains invalid characters.';
        }
    }

    foreach (['first_name', 'last_name', 'email'] as $required) {
        if ($data[$required] === '') {
            $errors[$required] = 'This field is required.';
        }
    }
    if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }

    $date = $input['birth_date'] ?? '';
    $data['birth_date'] = is_string($date) ? trim($date) : '';
    if ($data['birth_date'] !== '') {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $data['birth_date']);
        if (!$parsed || $parsed->format('Y-m-d') !== $data['birth_date'] || $parsed > new DateTimeImmutable('today')) {
            $errors['birth_date'] = 'Enter a valid date of birth.';
        }
    } elseif (!is_string($date)) {
        $errors['birth_date'] = 'Invalid value.';
    }
    return [$data, $errors];
}

function validate_cv(array|null $file): ?string
{
    if (!$file || !isset($file['error']) || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return 'Select a PDF resume up to 5 MB.';
    }
    if (!is_int($file['size']) || $file['size'] < 1 || $file['size'] > 5 * 1024 * 1024
        || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return 'The resume must be a PDF up to 5 MB.';
    }
    $handle = fopen($file['tmp_name'], 'rb');
    $signature = $handle ? fread($handle, 5) : false;
    if ($handle) {
        fclose($handle);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if ($signature !== '%PDF-' || $mime !== 'application/pdf') {
        return 'The resume must be a valid PDF file.';
    }
    return null;
}
