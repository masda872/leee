<?php
function productThumb(int $id, bool $hasPhoto): string {
    if (!$hasPhoto) return '<span class="cabinet-thumb thumbnail-empty" aria-hidden="true"></span>';
    return '<img class="cabinet-thumb" src="/photo.php?v=2&amp;id='.$id.'" loading="lazy" alt="" width="44" height="52">';
}

function avatarFace(string $url = '', int $size = 38): string {
    if ($url==='') return '<span class="default-avatar" aria-hidden="true"></span>';
    return '<img class="avatar-image" src="'.esc($url).'" alt="" width="'.$size.'" height="'.$size.'">';
}
