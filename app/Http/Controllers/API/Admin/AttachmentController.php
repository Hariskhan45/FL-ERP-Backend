<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Admin\Attachment;
use Illuminate\Http\Request;

class AttachmentController extends BaseAPIController
{
    public function uploadDocument(Request $request)
    {
        $request->validate([
            'document' => 'required',
            'name' => 'required|string',
            'source_type' => 'required|string',
            'source_id' => 'required|numeric',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $fileId = null;
                if ($request->hasFile('document')) {
                    $fileId = uploadMedia($request->file('document'), 'attachments/customer');
                }
                $attachment = new Attachment();
                $attachment->name = $request->name;
                $attachment->source_type = $this->getSourceType($request->source_type);
                $attachment->source_id = $request->source_id;
                $attachment->file_id = $fileId;
                $attachment->save();
                return $attachment;
            },
            'Attachment uploaded successfully',
            'Attachment could not be uploaded, Please try again!'
        );
    }

    public function deleteDocument(Request $request)
    {
        $request->validate([
            'id' => 'required|numeric',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $attachment = Attachment::query()->find($request->id);
                if ($attachment) {
                    $attachment->file->delete();
                    $attachment->delete();
                }
                return true;
            },
            'Attachment deleted successfully',
            'Attachment could not be deleted, Please try again!'
        );
    }

    public function getSourceType($sourceType)
    {
        return match ($sourceType) {
            'customer' => \App\Models\Sale\Customer::class,
            'vendor' => \App\Models\Purchase\Vendor::class,
            'employee' => \App\Models\HRM\Employee::class,
            default => null,
        };
    }
}
