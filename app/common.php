<?php

use taoser\SetArr;
use think\Request;
use think\facade\Db;
use think\facade\Session;

// 检查数据库表是否存在
if(!function_exists('has_table'))
{
    /**
     * 检查数据库表是否存在
     * @param string $table 表名
     * @param int $mode 模式，1：第一种方法（适合少数表），2：第二种方法（适合大量表）
     * @return bool
     * @throws \think\exception\ValidateException2：第二种方法（适合大量表）
     */
    function has_table(string $table, int $mode = 1): bool
    {
        // 1. 第一种方法，适合少数表（50个表内） 检查数据库是否存在
        if($mode == 1) {
            $tables = Db::connect()->getTables();
            $exists = in_array($table, $tables);
        } else{
            // 2. 第二种方法，适合大量表（50个表以上） 检查数据库是否存在
            $conn = Db::connect();
            $cfg = $conn->getConfig();
            $dbName = $cfg['database'];

            $result = Db::query(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = ? AND table_name = ? LIMIT 1",
                [$dbName, $table]
            );
            $exists = !empty($result);
        }
                
        return $exists;
    }
}
// 获取系统配置
if(!function_exists('system_config'))
{
    /**
     * 获取系统配置
     * @param string $name 配置键名
     * @param mixed $default 默认值
     * @return mixed
     */
    function system_config(string $name, mixed $default = null): mixed
    {
        $config = new \app\entity\SystemConfig();

        return $config->getValue($name, $default);
    }
}

// 设置系统配置
if(!function_exists('system_config_set'))
{
    /**
     * 设置系统配置
     * @param string $name 配置键名
     * @param mixed $value 配置值
     * @return mixed
     */
    function system_config_set(string $name, mixed $value): mixed
    {
        $config = new \app\entity\SystemConfig();
        return $config->setValue($name, $value);
    }
}

// 生成订单号
if(!function_exists('create_order_no'))
{
    /**
     * 生成唯一订单号
     * @param string $prefix 订单号前缀
     * @return string
     */
    function create_order_no(?string $prefix =''): string
    {
        $rand = str_pad(random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
        
        return $prefix . date('YmdHis') . substr(microtime(), 2, 6) . $rand;
    }
}

// 无限极菜单构建函数（高性能版 20260711）
if(!function_exists('build_tree')) {
    /**
     * 无限极菜单构建函数（高性能版 20260711）
     *
     * 采用引用映射方式构建树形结构，时间复杂度 O(n)
     * 支持自定义字段名，适合处理大量分类数据
     *
     * @param array $data 原始数据数组，每个元素必须包含 id、pid、sort 字段
     * @param string $sortField 排序字段名（默认'sort'，空字符串表示不排序）
     * @param int|string $rootPid 根节点父ID（默认0，表示顶级菜单）
     * @param string $idField 主键字段名（默认'id'）
     * @param string $pidField 父级ID字段名（默认'pid'）
     * @param string $childrenField 子节点存储字段名（默认'children'）
     * @param bool $asc 是否升序排序（默认true）
     * @return array 树形结构数组
     */
    function build_tree(
            array $data,
            string $sortField = '',
            $rootPid = 0,
            string $idField = 'id',
            string $pidField = 'pid',
            string $childrenField = 'children',
            bool $asc = true
        ): array 
    {
        // 空数据处理
        if (empty($data)) {
            return [];
        }

        // 使用array_column获取所有ID，确保ID存在

        // $ids = array_column($items, $idField);
        // if (in_array(null, $ids, true)) {
        //     throw new InvalidArgumentException("Missing or invalid value in '{$idField}' field");
        // }

        // 使用array_column获取所有PID，确保PID存在

        // $pids = array_column($items, $pidField);
        // if (in_array(null, $pids, true)) {
        //     throw new InvalidArgumentException("Missing or invalid value in '{$pidField}' field");
        // }

        // 如果指定了排序字段且数据中存在该字段才排序
        if ($sortField !== '') {

            // 检查排序字段是否存在

            // $sortValues = array_column($items, $sortField);
            // if (in_array(null, $sortValues, true)) {
            //     throw new InvalidArgumentException("Missing or invalid value in '{$sortField}' field");
            // }

            $firstItem = reset($data);
            if (is_array($firstItem) && array_key_exists($sortField, $firstItem)) {
                usort($data, function($a, $b) use ($sortField, $asc) {
                    $aVal = $a[$sortField] ?? 0;
                    $bVal = $b[$sortField] ?? 0;
                    return $asc ? $aVal <=> $bVal : $bVal <=> $aVal;
                });
            }
        }

        // 构建引用映射（核心优化）
        $tree = [];
        $refs = [];

        // 初始化引用映射并确保children字段存在
        foreach ($data as &$item) {
            $id = $item[$idField];
            $item[$childrenField] = [];
            $refs[$id] = &$item;
        }
        unset($item); // 解除引用

        // 构建树形结构
        foreach ($data as $item) {
            $id = $item[$idField];
            $pid = $item[$pidField];

            if ($pid === $rootPid) {
                // 根节点直接挂载树
                $tree[] = &$refs[$id];
            } elseif (isset($refs[$pid])) {
                // 子节点挂载父节点
                $refs[$pid][$childrenField][] = &$refs[$id];
            } 
            // 孤儿节点：默认丢弃，如需挂到根节点可取消下方注释
            // else {
            //     // $tree[] = &$refs[$id]; 
            // }

        }

        // 统一设置 isParent：children 不为空则 true，否则 false
        foreach ($refs as &$ref) {
            $ref['isParent'] = !empty($ref[$childrenField]);
        }
        unset($ref);

        return $tree;
    }
}

// 字符串按字节截取
if(!function_exists('cut_byte')) {
    /**
     * 按字节截取，兼容UTF8中文，不产生乱码，控制总字节不超限
     * @param string $str 原字符串
     * @param int $maxByte 最大字节数
     * @param string $suffix 截断后缀
     * @return string
     */
    function cut_byte(string $str, int $maxByte = 256, string $suffix = '...'): string
    {
        $str = trim($str);
        $rawLen = strlen($str);
        $suffixLen = strlen($suffix);

        if ($rawLen <= $maxByte) {
            return $str;
        }

        // 若最大字节不足以容纳后缀，直接返回空或仅后缀（根据业务决定）
        if ($maxByte <= $suffixLen) {
            return $suffix;
        }

        // 使用 mb_strcut 按字节截取，确保不破坏字符
        $temp = mb_strcut($str, 0, $maxByte - $suffixLen, 'UTF-8');
        
        return $temp . $suffix;
    }
}

// 提取纯文本，指定获取字符串长度，不包含标签
if(!function_exists('get_text_cut_str')) {
    /**
     * 去除HTML标签，纯文本安全截取，指定UTF-8
     * @param string $html 原始html
     * @param int $length 截取长度
     * @param string $suffix 截断后缀 默认 '...'
     * @return string
     */
    function get_text_cut_str(string $html, int $length = 150, string $suffix = '…'): string
    {
        $text = strip_tags($html);
        $text = htmlspecialchars_decode($text);
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = trim($text);

        if (mb_strlen($text, 'UTF-8') <= $length) {
            return $text;
        }

        return mb_substr($text, 0, $length, 'UTF-8') . $suffix;
    }

}

// 为某个关键词加a链接
if(!function_exists('add_link_to_first_keyword')) {
    /**
     * 只给 html 中第一个出现的关键词加 a 链接
     * @param string $html 原始html
     * @param string $keyword 关键词
     * @param string $href 链接地址
     * @param string $aAttr 额外 a 属性，例如 'target="_blank"'
     * @return string
     */
    function add_link_to_first_keyword(string $html, string $keyword, string $href, string $aAttr = 'target="_blank"'): string
    {
        if ($keyword === '' || $html === '') {
            return $html;
        }

        $dom = new DOMDocument();
        // 兼容中文，抑制 html5 警告
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $found = false;

        $walker = function(DOMNode $node) use (&$walker, &$found, $keyword, $href, $aAttr) {
            if ($found) return;

            if ($node instanceof DOMText) {
                $text = $node->nodeValue;
                $pos = mb_strpos($text, $keyword);
                if ($pos !== false) {
                    $fragment = $node->ownerDocument->createDocumentFragment();

                    // 前面文字
                    if ($pos > 0) {
                        $fragment->appendChild(new DOMText(mb_substr($text, 0, $pos)));
                    }
                    // a 标签
                    $a = $node->ownerDocument->createElement('a');
                    $a->setAttribute('href', $href);
                    if ($aAttr) {
                        // 简单拆分属性，也可以自行扩展
                        $parts = explode('=', $aAttr, 2);
                        if (count($parts) === 2) {
                            $name = trim($parts[0]);
                            $val = trim(trim($parts[1], '"'));
                            $a->setAttribute($name, $val);
                        }
                    }
                    $a->appendChild(new DOMText($keyword));
                    $fragment->appendChild($a);

                    // 后面剩余文字
                    $after = mb_substr($text, $pos + mb_strlen($keyword));
                    if ($after !== '') {
                        $fragment->appendChild(new DOMText($after));
                    }

                    $node->parentNode->replaceChild($fragment, $node);
                    $found = true;
                    return;
                }
            }

            // 跳过 a 标签内部，防止链接套链接
            if ($node->nodeName === 'a') {
                return;
            }

            foreach ($node->childNodes as $child) {
                $walker($child);
                if ($found) break;
            }
        };

        foreach ($dom->childNodes as $child) {
            $walker($child);
            if ($found) break;
        }

        return $dom->saveHTML();
    }

}

// 为一组关键词加a链接
if(!function_exists('add_link_to_first_multi_keywords')) {
   /**
     * 多个关键词，每个只给全文第一个匹配加 a 链接
     * @param string $html 原始html
     * @param array $map 格式 1.[关键词 => ['href'=>'xxx','color'=>'#ff0000','class'=>'kw-link'] | 字符串url], 2.['关键词' => 'http://xxx']
     * @param array $attrs 公共属性，默认 ['target'=>'_blank']
     * @return string
     */
    function add_link_to_first_multi_keywords(string $html, array $map, array $attrs = ['target' => '_blank']): string
    {
        if (empty($map) || trim($html) === '') {
            return $html;
        }

        $handled = [];
        foreach ($map as $kw => $cfg) {
            // 兼容简写：直接传 url 字符串
            if (is_string($cfg)) {
                $map[$kw] = [
                    'href'  => $cfg,
                    'color' => '',
                    'class' => '',
                ];
            }
            $handled[$kw] = false;
        }

        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $walker = function (DOMNode $node) use (&$walker, &$handled, $map, $attrs) {
            if (!in_array(false, $handled, true)) {
                return;
            }
            // 跳过 a 内部，防止嵌套链接
            if ($node->nodeName === 'a') {
                return;
            }

            if ($node instanceof DOMText) {
                $text = $node->nodeValue;
                foreach ($handled as $kw => $done) {
                    if ($done) continue;
                    $pos = mb_strpos($text, $kw);
                    if ($pos !== false) {
                        $cfg = $map[$kw];
                        $fragment = $node->ownerDocument->createDocumentFragment();

                        if ($pos > 0) {
                            $fragment->appendChild(new DOMText(mb_substr($text, 0, $pos)));
                        }

                        $a = $node->ownerDocument->createElement('a');
                        $a->setAttribute('href', $cfg['href']);

                        // 公共属性
                        foreach ($attrs as $k => $v) {
                            $a->setAttribute($k, $v);
                        }
                        // 单独颜色
                        if (!empty($cfg['color'])) {
                            $a->setAttribute('style', 'color:' . $cfg['color'] . ';');
                        }
                        if (!empty($cfg['class'])) {
                            $a->setAttribute('class', $cfg['class']);
                        }

                        $a->appendChild(new DOMText($kw));
                        $fragment->appendChild($a);

                        $afterText = mb_substr($text, $pos + mb_strlen($kw));
                        if ($afterText !== '') {
                            $fragment->appendChild(new DOMText($afterText));
                        }

                        $node->parentNode->replaceChild($fragment, $node);
                        $handled[$kw] = true;
                        break;
                    }
                }
                return;
            }

            foreach ($node->childNodes as $child) {
                $walker($child);
                if (!in_array(false, $handled, true)) break;
            }
        };

        foreach ($dom->childNodes as $child) {
            $walker($child);
            if (!in_array(false, $handled, true)) break;
        }

        return $dom->saveHTML();
    }

}

if(!function_exists('get_all_media')) {
    function get_all_media(string $html): array
    {
        libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $doc->loadHTML($html);
        libxml_clear_errors();

        $xpath = new \DOMXPath($doc);

        $tagMap = [
            'img'   => ['group' => 'image', 'attrs' => ['data-src', 'src'], 'has_source' => false],
            'video' => ['group' => 'video', 'attrs' => ['src'], 'has_source' => true],
            'audio' => ['group' => 'audio', 'attrs' => ['src'], 'has_source' => true],
        ];

        $result = [
            'image' => [],
            'video' => [],
            'audio' => [],
        ];

        foreach ($tagMap as $tag => $cfg) {
            $nodes = $xpath->query("//{$tag}");
            if (!$nodes) continue;
            foreach ($nodes as $node) {
                $urls = [];

                foreach ($cfg['attrs'] as $attr) {
                    $val = trim($node->getAttribute($attr));
                    if ($val !== '') {
                        $urls[] = $val;
                        break;
                    }
                }

                if ($cfg['has_source']) {
                    $sources = $xpath->query('./source', $node);
                    foreach ($sources as $source) {
                        $src = trim($source->getAttribute('src'));
                        if ($src !== '') {
                            $urls[] = $src;
                        }
                    }
                }

                foreach ($urls as $url) {
                    if (str_starts_with($url, 'data:')) continue;
                    $result[$cfg['group']][] = $url;
                }
            }
        }

        foreach ($result as $key => &$list) {
            $list = array_values(array_unique($list));
        }
        unset($list);

        return $result;
    }
}

//根据评论时间查询是否已过修改期
function getLimtTime(string $create_time)
{
    $nt = time();
    $lt = intval(($nt - strtotime($create_time))/86400);
    
    return $lt;
}

//按钮权限检查
function checkRuleButton(string $rules_button)
{
	return request()->admin->hasPerm($rules_button);

}

//提取内容第一张图片
function getOnepic(string $str)
{
    //匹配格式为 <img src="http://img.com" />
    $pattern = "/<[img|IMG].*?src=[\'|\"](.*?(?:[\.gif|\.jpg|\.png]))[\'|\"].*?[\/]?>/";
    //匹配格式为 img[/storage/1/article_pic/20220428/6c2647d24d5ca2c179e4a5b76990c00c.jpg]
    $pattern2 = "/(?<=img\[)[^\]]*(?=\])/";

    preg_match($pattern, $str, $matchContent);
    if(isset($matchContent[1])){
        $img = $matchContent[1];
        return $img;
    } 
    //$temp="./images/no-image.jpg";//在相应位置放置一张命名为no-image的jpg图片
    preg_match($pattern2, $str, $matchContent2);
    if(isset($matchContent2[0])){
        $img = $matchContent2[0];
        return $img;
    }
    
    return false;
}

if (!function_exists('get_all_img')) {
    /**
     * 正则提取html字符串中所有图片
     * @param string $text
     * @return array
     */
    function get_all_img(string $text)
    {
        // 定义正则表达式来匹配图片链接，支持更多图片格式
        $pattern = '/<img[^>]+src=["\']([^"\']+\.(jpg|jpeg|png|gif|svg))["\']/i';
        $imageLinks = [];
        if (preg_match_all($pattern, $text, $matches)) {
            $imageLinks = $matches[1];
        }

        return $imageLinks;
    }
}

if(!function_exists('get_all_imgs')) {
    /**
    * PHP >= 8.4 提取全部图片，过滤 base64
     * 优先 data-src，其次 src
     * @param string $html
     * @return array
     */
    function get_all_imgs(string $html)
    {
        $doc = new DOM\HTMLDocument();
        $doc->loadHTML($html);
        $xpath = new DOMXPath($doc);

        $list = [];
        $imgs = $xpath->query('//img');

        foreach ($imgs as $img) {
            // 优先 data-src，没有再取 src
            $dataSrc = trim($img->getAttribute('data-src'));
            $src = trim($img->getAttribute('src'));
            $url = $dataSrc ?: $src;

            if ($url === '') continue;
            // 过滤 base64
            if (str_starts_with($url, 'data:')) continue;

            $list[] = $url;
        }

        // 去重
        $list = array_values(array_unique($list));
        return $list;
    }
}

if (!function_exists('get_one_video')) {
    /**
     * 提取字符串中第一个视频
     * @param string $str
     * @return array
     */
    function get_one_video(string $str)
    {
        //$pattern_video = "/(src)=( \\\?)([\"|' ]?)([^ \"'>]+\.(swf|flv|mp4|rmvb|avi|mpeg|ra|ram|mov|wmv)((\?[^ \"'>]+)?))\\2\\3/i";
        // $pattern_music = "/(src)=( \\\?)([\"|' ]?)([^ \"'>]+\.(mp3|wav|wma|ogg|ape|acc))\\2\\3/i";
        // $pattern_img = "/(src)=( \\\?)([\"|' ]?)([^ \"'>]+\.(gif|jpg|jpeg|bmp|png))\\2\\3/i";

        //匹配格式为 <video src="http://img.com" > </video> 的视频
        $pattern = "/<[video|VIDEO][\s\S]*src=[\'|\"](.*?(?:[\.mp4|\.mkv|\.flv|\.avi]))[\'|\"].*?[<\/video]>/";
        preg_match($pattern, $str, $matchs);
        if(isset($matchs[1])) {
            return $matchs[1];
        }
        return [];
    }
}

if (!function_exists('get_all_video')) {
    /**
     * 正则提取html字符串中所有视频
     * @param $str
     * @return array
     */
    function get_all_video(string $str)
    {
        // 1.匹配格式为 <video src="http://img.com" > </video> 的视频
        // $pattern = "/<[video|VIDEO][\s\S]*src=[\'|\"](.*?(?:[\.mp4|\.mkv|\.flv|\.avi]))[\'|\"].*?[<\/video]>/";

        // 2.匹配 <video ... src="xxx.mp4" ... ></video>，忽略大小写
        // $pattern = '/<video\b[^>]*\s+src\s*=\s*([\'"])(.*?\.(mp4|mkv|flv|avi))\1[^>]*>[\s\S]*?<\/video>/i';

        // 不限制后缀，只要拿到 video 的 src（推荐更通用）
        $pattern = '/<video\b[^>]*\s+src\s*=\s*([\'"])(.*?)\1[^>]*>[\s\S]*?<\/video>/i';

        preg_match_all($pattern, $str,$matchs);
        // $matches[2] 就是捕获到的链接
        if (!empty($matchs[2])) {
            return array_unique($matchs[2]);
        }

        return [];
    }
}

if (!function_exists('get_all_videos')) {
    /**
     * dom提取html字符串中所有视频
     * @param $str
     * @return array
     */
    function get_all_videos(string $str)
    {
        // 正则解析 HTML 只适合简单、可控的富文本（比如你 CMS 里的编辑器内容）；如果是复杂嵌套、属性换行、注释里藏标签，稳妥方案是用 `DOMDocument`。
        // DOM 版本（更健壮，适合 ThinkPHP 项目）

        $urls = [];
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML($str);
        libxml_clear_errors();

        foreach ($dom->getElementsByTagName('video') as $video) {
            $src = $video->getAttribute('src');
            if ($src !== '') {
                $urls[] = $src;
            }
        }
        return array_unique($urls);

    }
}

//判断蜘蛛函数
function find_spider(){
    $useragent = strtolower(request()->header('user-agent'));
    if(empty($useragent)) return false;
    
    $spider_arr = [
        'spider',
        'bot',
        'slurp',
        'ia_archiver',
    ];

    foreach($spider_arr as $spider){
        $spider = strtolower($spider);
        if(strstr($useragent, $spider)){
            return true;
        }
    }

    return false;
}

if (!function_exists('__')) {
    /**
     * 获取语言变量值
     * @param string $name 语言变量名
     * @param array  $vars 动态变量值
     * @param string $lang 语言
     * @return mixed
     */
    function __($name, $vars = [], $lang = '')
    {
        if (is_numeric($name) || !$name) {
            return $name;
        }
        if (!is_array($vars)) {
            $vars = func_get_args();
            array_shift($vars);
            $lang = '';
        }
        return \think\facade\Lang::get($name, $vars, $lang);
    }
}

// 压缩html、js
if (!function_exists('minify_html')) {

    /**
     * HTML 压缩，清理注释、多余空白，内嵌简易处理 JS 注释
     * @param string $html
     * @return string
     */
    function minify_html(string $html): string
    {
        $html = preg_replace_callback(
            '#(<pre\b[^>]*>.*?</pre>|<textarea\b[^>]*>.*?</textarea>|<script\s+type=["\']text/template["\'][^>]*>.*?</script>)#is',
            function ($match) {
                // 标记保护区块，后续不处理
                return '##SAFE_BLOCK##' . base64_encode($match[1]) . '##SAFE_BLOCK##';
            },
            $html
        );

        // 移除 HTML 注释 <!-- -->
        $html = preg_replace('/<!--[\s\S]*?-->/', '', $html);

        // script 标签内简易移除 JS 注释（简单版）
        $html = preg_replace_callback(
            '#(<script(?!\s+type=["\']text/template["\'])[^>]*>)(.*?)(</script>)#is',
            function ($m) {
                $js = $m[2];
                // 多行注释
                $js = preg_replace('#/\*[\s\S]*?\*/#', '', $js);
                // 单行注释（简单，不能完美识别引号内 //）
                $js = preg_replace('#^\s*//.*$#m', '', $js);
                return $m[1] . $js . $m[3];
            },
            $html
        );

        // style 内 CSS 注释
        $html = preg_replace_callback(
            '#(<style[^>]*>)(.*?)(</style>)#is',
            function ($m) {
                $css = preg_replace('#/\*[\s\S]*?\*/#', '', $m[2]);
                return $m[1] . $css . $m[3];
            },
            $html
        );

        // 合并多余空白、换行、制表
        $html = preg_replace('/\s+/', ' ', $html);
        $html = trim($html);

        // 还原保护区块
        $html = preg_replace_callback(
            '/##SAFE_BLOCK##([a-zA-Z0-9+\/=]+)##SAFE_BLOCK##/',
            function ($m) {
                return base64_decode($m[1]);
            },
            $html
        );

        return $html;
    }
}

function advanced_compress_html_js(string $code) {
    // 去除html注释
    $code = preg_replace('~<!--.*?-->~s', '', $code);
    // // 去除单行注释 不包括网址中的//
    // $code = preg_replace('~(?:^|[^:])//.*$~m', '', $code);
    // // 去除多行注释
    $code = preg_replace('/\/\*.*?\*\//s', '', $code);
    // halt($code);
    // 先处理JavaScript部分，合并变量声明（简单示例）
    // $jsPattern = '/var\s+([a-zA-Z_][a-zA-Z0 - 9_]*)\s*=\s*([^;]+);\s*var\s+([a-zA - Z_][a-zA - Z0 - 9_]*)\s*=\s*([^;]+);/';
    // $code = preg_replace($jsPattern, 'var $1 = $2; var $3 = $4;', $code);
    // 处理HTML标签属性，去除属性值前后多余的空格
    // $htmlPattern = '/(\<[a - zA - Z]+)(\s+[a - zA - Z_]+="\s*([^"]+)\s*")/';
    // $code = preg_replace($htmlPattern, '$1 $2', $code);
    // 去除换行符和制表符等空白字符（与之前类似）
    $code = str_replace("\n", "", $code);
    $code = str_replace("\t", "", $code);
    // $code = preg_replace('/\s+/', ' ', $code);

    return $code;
}

// 文件压缩
function compressHtmlJs(string $html) {
    // 移除 HTML 注释
    $html = preg_replace('/<!--(?!\[if|\<\!\[endif\])(.*?)-->/is', '', $html);

    // 移除 JS 多行注释
    $html = preg_replace('/\/\*(.*?)\*\//is', '', $html);

    // 移除 JS 单行注释 排除网址外的单行注释
    $html = preg_replace_callback(
        '/(https?:\/\/[^\s<>]*|\/\/.*?(\n|$))/',
        function ($matches) {
            if (str_starts_with($matches[0], '//')) {
                return isset($matches[2]) ? $matches[2] : '';
            }
            return $matches[0];
        }, $html);

    // 移除 JS 单行注释 正则以//开头，内容中不包含>，以换行符结尾的单行注释给移除
    // $html = preg_replace_callback('/\/\/([^>\r\n]*)(\n|\r\n)/', function ($matches) {
    //     return $matches[2];
    // }, $html);

    // 压缩 HTML 空白字符
    $html = preg_replace('/\s+/', ' ', $html);
    $html = preg_replace('/>\s+</', '><', $html);

    return $html;

}



