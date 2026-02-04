<?php

namespace App\Traits;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;

trait DBTransactionTrait
{
    use ResponseTrait;

    public function doDBTransaction(callable $callback, string $successMessage, string $errorMessage): JsonResponse
    {
        DB::beginTransaction();
        try {
            $result = $callback();
            DB::commit();
            
            if ($result !== null) {
                return $this->sendResponse($result, $successMessage);
            }
            
            return $this->sendSuccess($successMessage);
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->sendError($errorMessage, $e->getMessage() . ' at line ' . $e->getLine() . ' in ' . $e->getFile());
        }
    }
}
