<?php $myCharacters = array_values( array_filter(namyu_characters(true), static fn(array $row): bool => (int) $row['ownerId'] === (int) $user['id']), ); $primaryCharacter = namyu_primary_character((int) $user['id']); ?>
<section>
    <h2>내 캐릭터와 마이룸</h2>
    <div class="notice-list">
        <?php foreach($myCharacters as $myCharacter): $assignedRoom=namyu_room((int)$myCharacter['id']); ?>
        <div class="my-character-row">
            <strong><?= namyu_escape($myCharacter['name']) ?><?php if ((int) $myCharacter['id'] === $primaryCharacter): ?> <small>대표</small><?php endif; ?></strong>
            <?php if ((int) $myCharacter['id'] !== $primaryCharacter && $myCharacter['status'] === 'approved'): ?>
            <form method="post" action="/characters/primary"><input type="hidden" name="csrf_token" value="<?= namyu_escape(namyu_csrf_token()) ?>"><input type="hidden" name="return" value="/mypage"><input type="hidden" name="character_id" value="<?= (int) $myCharacter['id'] ?>"><button>대표로 설정</button></form>
            <?php endif; ?>
            <a href="/characters?id=<?= (int) $myCharacter['id'] ?>">프로필</a>
            <?php if($assignedRoom&&(int)$assignedRoom['enabled']): ?>
            <a href="/myroom?character=<?= (int) $myCharacter['id'] ?>">마이룸 꾸미기</a>
            <?php else: ?>
            <small>마이룸 미부여</small>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if(!$myCharacters): ?>
        <p class="notice-empty">연결된 캐릭터가 없습니다.</p>
        <?php endif; ?>
    </div>
</section>
