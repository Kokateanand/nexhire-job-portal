<?php
/**
 * Trait AdminCmsTrait
 * Composes modular CMS, ads, blogs, FAQs, menus, communities, and page management traits.
 */
require_once __DIR__ . '/Cms/AdminCmsSupportBlogTrait.php';
require_once __DIR__ . '/Cms/AdminAdsTrait.php';
require_once __DIR__ . '/Cms/AdminFaqCommunityTrait.php';
require_once __DIR__ . '/Cms/AdminCmsPagesSeoTrait.php';

trait AdminCmsTrait {
    use AdminCmsSupportBlogTrait,
        AdminAdsTrait,
        AdminFaqCommunityTrait,
        AdminCmsPagesSeoTrait;
}
