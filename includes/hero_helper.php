<?php
// includes/hero_helper.php
declare(strict_types=1);

/**
 * Lấy danh sách Hero Banner đang HIỂN THỊ cho 1 trang cụ thể.
 *
 * @param PDO    $pdo
 * @param string $trang  Giá trị ENUM: 'TRANG_CHU', 'TUI', 'KINH'
 * @return array
 */
function getActiveHeroBanners(PDO $pdo, string $trang): array
{
    $sql = "
        SELECT MaHero, Trang, TieuDe, MoTa,
               Nut1_Text, Nut1_Link,
               Nut2_Text, Nut2_Link,
               Nut3_Text, Nut3_Link,
               AnhNen, TrangThai, ThuTu
        FROM hero_banner
        WHERE Trang = :trang
          AND TrangThai = 'HienThi'
        ORDER BY ThuTu ASC, MaHero ASC
    ";

    $st = $pdo->prepare($sql);
    $st->execute([':trang' => $trang]);

    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    return $rows ?: [];
}
