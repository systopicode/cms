<?php
declare(strict_types=1);

namespace Systopic\System\Auth {
    final class Approval
    {
        public static array $requests = [];
        public static function required(): bool { return true; }
        public static function change(string $action, array $target, mixed $revision): bool
        {
            self::$requests[] = [$action, $target, $revision];
            return false;
        }
    }
}
namespace {
    use Systopic\Cms\Pages\PublicationApproval;
    use Systopic\Cms\Tables\Pages\Model;
    use Systopic\System\Auth\Approval;

    require dirname(__DIR__,2).'/system/tests/bootstrap.php';
    $page = Model::withId(37);
    $page->languageIso = 'de';
    $page->label = "Insel\n02";
    $page->isPublished = false;
    check('draft stays editable',PublicationApproval::check($page,5,'text01','draft'));
    check('sidebar publication waits',!PublicationApproval::check($page,5,'is_published','1'));
    check('menu publication waits',!PublicationApproval::check($page,5,'is_published',true));
    check('same decision for menu and sidebar',Approval::$requests[0]===Approval::$requests[1]);
    [$action,$target,$previous]=Approval::$requests[0];
    check('scope and title',$action==='pages.publish' && $target===['node'=>5,'page'=>37,'language'=>'de','title'=>'Insel 02']);
    $page->text01 = 'Revised';
    check('bind the page revision',PublicationApproval::revision($page)!==$previous[0]);
    $page->isPublished = true;
    check('unchanged field',PublicationApproval::check($page,5,'text01','Revised'));
    check('live change requires approval',!PublicationApproval::check($page,5,'text01','new'));
    check('live permission',end(Approval::$requests)[0]==='pages.live');
    check('schedule requires approval',!PublicationApproval::check($page,5,'start_publishing','2030-01-01 14:15'));
    check('schedule permission',end(Approval::$requests)[0]==='pages.schedule');
    check('unpublish requires approval',!PublicationApproval::check($page,5,'is_published','0'));
    check('unpublish permission',end(Approval::$requests)[0]==='pages.unpublish');
}
