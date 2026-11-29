<?php

namespace App\Approvals;

/**
 * Persetujuan butuh konfirmasi master (lihat Contracts\ConfirmableApproval) yang belum diberikan.
 */
class ApprovalConfirmationRequiredException extends ApprovalException {}
