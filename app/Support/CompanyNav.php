<?php

namespace App\Support;

use App\Enums\Channel;
use App\Models\Company;
use App\Models\User;
use Closure;

/**
 * Menu trái của khu vực làm việc theo công ty (Dashboard + các module được bật).
 *
 * Mỗi module tự đăng ký nhóm menu của mình trong service provider:
 *
 *   CompanyNav::register(function (User $user, Company $company) {
 *       if (! module bật cho công ty) return null;
 *       return ['key' => 'radar', 'label' => 'Radar', 'items' => [
 *           CompanyNav::item(route('radar.company.trends'), 'ti-trending-up', 'Trend cho bạn', 'radar.company.trends'),
 *       ]];
 *   });
 *
 * Công ty chưa mở gói nào thì menu chỉ có Dashboard; mở thêm gói thì thêm nhóm mới.
 */
class CompanyNav
{
    /** @var array<int, Closure(User, Company): ?array> */
    private static array $resolvers = [];

    public static function register(Closure $resolver): void
    {
        self::$resolvers[] = $resolver;
    }

    /** Dùng trong test. */
    public static function flush(): void
    {
        self::$resolvers = [];
    }

    /**
     * Một mục menu.
     *
     * @param  string|array<int, string>  $activeRoutes  tên route (có thể dùng *) để đánh dấu đang xem
     */
    public static function item(string $href, string $icon, string $text, string|array $activeRoutes, array $extra = []): array
    {
        return [
            'href' => $href,
            'icon' => $icon,
            'text' => $text,
            'active' => request()->routeIs(...(array) $activeRoutes),
        ] + $extra;
    }

    /**
     * Nhóm có 'label' → nhóm thu gọn được; nhóm không có 'label' → các mục đứng riêng ngay dưới Dashboard.
     * 'order' (mặc định 100) quyết định thứ tự.
     *
     * @return array{top: array, groups: array}
     */
    public static function for(User $user, Company $company): array
    {
        $top = [self::dashboardItem($company)];
        $groups = [];
        $resolved = [];
        foreach (self::$resolvers as $resolver) {
            $group = $resolver($user, $company);
            if ($group && ! empty($group['items'])) {
                $resolved[] = $group;
            }
        }
        usort($resolved, fn ($a, $b) => ($a['order'] ?? 100) <=> ($b['order'] ?? 100));
        foreach ($resolved as $group) {
            if (empty($group['label'])) {
                array_push($top, ...$group['items']);
            } else {
                $groups[] = $group;
            }
        }

        return ['top' => $top, 'groups' => $groups];
    }

    /**
     * Mục Dashboard (tổng) kèm menu con theo kênh: chỉ kênh đã có nguồn được kết nối.
     * Liên kết giữ nguyên khoảng thời gian đang xem (range.js cập nhật lại khi đổi khoảng).
     */
    private static function dashboardItem(Company $company): array
    {
        $query = request()->only(['range', 'from', 'to', 'compare', 'group']);
        $widget = request()->route('widget');
        // Trang chi tiết widget: đánh dấu đúng dashboard chứa widget
        $widgetChannel = request()->routeIs('widgets.show') && is_object($widget) ? $widget->dashboard?->channel : null;
        $currentChannel = request()->routeIs('dashboard.channel') ? request()->route('channel') : null;
        $currentChannel = $currentChannel instanceof Channel ? $currentChannel->value : $currentChannel;

        $children = [];
        foreach (Channel::connectedFor($company) as $channel) {
            $children[] = [
                'href' => route('dashboard.channel', ['channel' => $channel->value] + $query),
                'icon' => $channel->icon(),
                'text' => $channel->label(),
                'active' => $currentChannel === $channel->value || $widgetChannel === $channel->value,
                'keep_range' => true,
            ];
        }

        $item = self::item(route('dashboard', $query), 'ti-layout-dashboard', 'Dashboard', 'dashboard', ['keep_range' => true]);
        $item['active'] = $item['active'] || ($widgetChannel === Channel::OVERVIEW);
        $item['children'] = $children;

        return $item;
    }
}
