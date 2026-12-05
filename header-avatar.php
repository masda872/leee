<?php $hasAvatar=$me && query('SELECT 1 FROM member_avatar WHERE member_id=?',[$me['id']])->fetchColumn(); ?>
<a class="profile-link" href="/account.php" aria-label="<?=$me?'Профиль':'Вход в аккаунт'?>">
<?php if($hasAvatar): ?><img src="/avatar.php" alt="" width="38" height="38"><?php else: ?><span class="default-avatar" aria-hidden="true"></span><?php endif; ?>
</a>
