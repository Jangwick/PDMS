<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

/**
 * A learning material of a course module: an uploaded file or a link to a video.
 */
class ModuleMaterial extends Model
{
    use Archivable;
    /** Everything but the file's bytes, which are only read to download it. */
    public const LISTED = ['id', 'course_module_id', 'type', 'title', 'url', 'file_name', 'mime_type', 'size_bytes', 'created_at'];

    /**
     * Largest upload, in kilobytes. The hosted server refuses request bodies over 4.5 MB.
     * ponytail: files live in the database; move to object storage (Supabase Storage with
     * direct uploads) when larger files or many of them are needed.
     */
    public const MAX_KILOBYTES = 4096;

    protected $fillable = [
        'course_module_id',
        'type',
        'title',
        'url',
        'file_name',
        'mime_type',
        'size_bytes',
        'content',
        'created_by',
    ];

    protected $hidden = [
        'content',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
    ];

    public function module()
    {
        return $this->belongsTo(CourseModule::class, 'course_module_id');
    }
}
