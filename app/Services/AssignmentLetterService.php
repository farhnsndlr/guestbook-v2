<?php

namespace App\Services;

use App\Models\AssignmentLetter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AssignmentLetterService
{
    protected string $disk = 'assignment-letters';

    // PRD: configurable 10MB default (ADR-007)
    protected int $maxFileSize = 10240; // KB

    /**
     * Upload and attach an assignment letter to an assignable entity.
     *
     * If a letter already exists, it will be replaced.
     *
     * @throws \InvalidArgumentException
     */
    public function upload(mixed $assignable, UploadedFile $file): AssignmentLetter
    {
        $this->validatePdf($file);

        return DB::transaction(function () use ($assignable, $file) {
            // Remove existing letter if present (soft delete + physical delete)
            $existing = $assignable->assignmentLetter;
            if ($existing) {
                $this->delete($existing);
            }

            $path = Storage::disk($this->disk)->putFile('', $file);

            return AssignmentLetter::create([
                'assignable_type' => $assignable->getMorphClass(),
                'assignable_id' => $assignable->id,
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_size' => $file->getSize(),
            ]);
        });
    }

    /**
     * Replace the assignment letter on an assignable entity with a new file.
     */
    public function replace(mixed $assignable, UploadedFile $file): AssignmentLetter
    {
        return $this->upload($assignable, $file);
    }

    /**
     * Soft delete metadata and physically delete the stored file.
     */
    public function delete(AssignmentLetter $letter): void
    {
        DB::transaction(function () use ($letter) {
            // Delete physical file
            if (Storage::disk($this->disk)->exists($letter->file_path)) {
                Storage::disk($this->disk)->delete($letter->file_path);
            }

            // Soft delete the record
            $letter->delete();
        });
    }

    /**
     * Generate a temporary URL for viewing (if supported by disk driver).
     */
    public function previewUrl(AssignmentLetter $letter): ?string
    {
        return Storage::disk($this->disk)->temporaryUrl(
            $letter->file_path,
            now()->addMinutes(5),
        );
    }

    /**
     * Delete all letters for a given assignable entity.
     * Used when the parent entity is being deleted.
     */
    public function deleteAllFor(mixed $assignable): void
    {
        $letters = $assignable->assignmentLetter()
            ->withTrashed()
            ->get();

        foreach ($letters as $letter) {
            if (Storage::disk($this->disk)->exists($letter->file_path)) {
                Storage::disk($this->disk)->delete($letter->file_path);
            }
            $letter->forceDelete();
        }
    }

    /**
     * Validate that the uploaded file is a PDF within size limits.
     *
     * @throws \InvalidArgumentException
     */
    protected function validatePdf(UploadedFile $file): void
    {
        if ($file->getMimeType() !== 'application/pdf') {
            throw new \InvalidArgumentException('Hanya file PDF yang diizinkan.');
        }

        if ($file->getSize() > $this->maxFileSize * 1024) {
            throw new \InvalidArgumentException('Ukuran file maksimal 10MB.');
        }
    }
}
