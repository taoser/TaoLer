layui.define(function(exports){
    var $ = layui.jquery;
    var layer = layui.layer;

    // 编辑器实例缓存，支持多个编辑器
    const instanceCache = {};

    var t = {
        /**
         * 渲染富文本编辑器
         * @param {Object} options
         * options.elem 选择器
         * options.uploadUrl 上传接口基础地址
         * options.imagePrependUrl 图片地址前缀
         * @returns {Object} editor实例
         */
        render: function(options) {
            const elem = options.elem;
            const lang = options.lang || 'zh-Hans';
            const uploadUrl = options.uploadUrl;
            const IMG_Prepend_Url = options.imagePrependUrl;

            const TINY_JS_URL = options.tinyUrl || (layui.cache.base + 'editor/tinymce/tinymce.min.js');

            // 防止重复初始化
            if(instanceCache[elem]){
                return instanceCache[elem];
            }

            let UPLOAD_IMAGE = uploadUrl + '?type=image';
            let UPLOAD_MEDIA = uploadUrl + '?type=video';
            let UPLOAD_FILE = uploadUrl + '?type=file'; //修复缺少?

            const tinymceOpts = {
                selector: elem,
                license_key: 'gpl',
                language:lang,
                // autoresize 自动高度
                min_height: 600,
                max_height: 750,
                autoresize_bottom_margin: 20,
                autoresize_overflow_padding: 10,

                plugins: [
                    'lists',
                    'advlist',
                    'autolink',
                    'anchor',
                    'autosave',
                    'visualblocks',
                    'code',
                    'charmap',
                    'codesample',
                    'directionality',
                    'emoticons',
                    'image',
                    'insertdatetime',
                    'link',
                    'table',
                    'media',
                    'pagebreak',
                    'wordcount',
                    'preview',
                    'axupimgs',
                    'nonbreaking',
                    'searchreplace',
                    'bdmap',
                    'dlink',
                    'dhtml',
                    'formatpainter',
                    'autoresize',
                    'assetlib'
                ],

                toolbar: "undo redo bold forecolor fontsize | alignleft aligncenter bullist numlist | emoticons assetlib image media | link dlink dhtml blockquote codesample | styles searchreplace preview code",
                menubar: false,
                //粘贴过滤
                paste_as_text: false,
                paste_remove_styles: true,
                paste_remove_styles_if_webkit: true,
                paste_strip_class_attributes: 'all',
                branding: false,
                icons_url: '/static/addons/taonyeditor/js/iconfont.js',
                autosave_prefix: "editor-autosave-{path}{query}-{id}-",
                autosave_restore_when_empty: false,

                relative_urls: false,
                convert_urls: false,
                image_dimensions: false,
                image_prepend_url: IMG_Prepend_Url,

                file_picker_types: 'file image media',

                // ========== 放到init内部，可直接访问上层变量 ==========
                file_picker_callback: function(callback, value, meta) {
                    let filetype = '.pdf, .txt, .zip, .rar, .7z, .doc, .docx, .xls, .xlsx, .ppt, .pptx, .mp3, .mp4, .jpg, .jpeg, .png, .gif';
                    let upurl = uploadUrl;

                    if(meta.filetype === 'image') {
                        filetype = '.jpg, .jpeg, .png, .gif';
                        upurl = UPLOAD_IMAGE;
                    } else if(meta.filetype === 'media') {
                        filetype = '.mp3, .mp4';
                        upurl = UPLOAD_MEDIA;
                    } else if(meta.filetype === 'zip'){
                        filetype = '.zip, .rar, .7z';
                        upurl = UPLOAD_FILE;
                    }

                    const input = document.createElement('input');
                    input.setAttribute('type', 'file');
                    input.setAttribute('accept', filetype);
                    input.click();

                    input.onchange = function() {
                        const file = this.files[0];
                        if(!file) return;

                        if(meta.filetype === 'image') {
                            imageCompress(file, {quality: 0.6}, function(res){
                                const compressFile = convertBase64UrlTo(res, file.name);
                                const xhr = new XMLHttpRequest();
                                xhr.withCredentials = false;
                                xhr.open('POST', upurl);
                                const loadIndex = layer.load(2);
                                xhr.onload = function() {
                                    layer.close(loadIndex);
                                    if (xhr.status !== 200) {
                                        layer.alert('上传错误：' + xhr.status,{shift: 6});
                                        return;
                                    }
                                    const json = JSON.parse(xhr.responseText);
                                    if (!json || typeof json.location != 'string') {
                                        layer.alert(json.msg || '上传返回格式异常',{shift: 6});
                                        return;
                                    }
                                    callback(json.location);
                                };
                                const formData = new FormData();
                                formData.append('file', compressFile, compressFile.name );
                                xhr.send(formData);
                            })
                        } else {
                            const xhr = new XMLHttpRequest();
                            xhr.withCredentials = false;
                            xhr.open('POST', upurl);
                            const loadIndex = layer.load(2);
                            xhr.onload = function() {
                                layer.close(loadIndex);
                                if (xhr.status !== 200) {
                                    layer.alert('上传错误：' + xhr.status,{shift: 6});
                                    return;
                                }
                                const json = JSON.parse(xhr.responseText);
                                if (!json || typeof json.location != 'string') {
                                    layer.alert(json.msg || '上传返回格式异常',{shift: 6});
                                    return;
                                }
                                callback(json.location);
                            };
                            const formData = new FormData();
                            formData.append('file', file, file.name );
                            xhr.send(formData);
                        }
                    }
                },

                codesample_languages: [
                    {text: 'HTML/XML', value: 'markup'},
                    {text: 'JavaScript', value: 'javascript'},
                    {text: 'CSS', value: 'css'},
                    {text: 'PHP', value: 'php'},
                    {text: 'Ruby', value: 'ruby'},
                    {text: 'Python', value: 'python'},
                    {text: 'Java', value: 'java'},
                    {text: 'C', value: 'c'},
                    {text: 'C#', value: 'csharp'},
                    {text: 'C++', value: 'cpp'}
                ],
                content_style: `
                    body { font-family: "Microsoft YaHei",sans-serif; font-size:14px; line-height:1.7; }
                    img { max-width:100%; height:auto; }
                    table { border-collapse:collapse; width:100%; }
                    td,th { border:1px solid #ccc; padding:4px 8px; }
                `,
                font_size_formats: '10px 12px 14px 16px 18px 24px 36px 48px 56px 72px',
                font_formats: '微软雅黑=Microsoft YaHei,Helvetica Neue,PingFang SC,sans-serif;苹果苹方=PingFang SC,Microsoft YaHei,sans-serif;宋体=simsun,serif;仿宋体=FangSong,serif;黑体=SimHei,sans-serif;Arial=arial,helvetica,sans-serif;Arial Black=arial black,avant garde;Book Antiqua=book antiqua,palatino;',
                default_link_target: "_blank",
                link_assume_external_targets:true,
                mobile: {
                    menubar: false,
                    plugins: 'autosave lists link autolink image media',
                    toolbar: 'emoticons undo bold link styles image media'
                },
                setup: function(editor){
                    editor.on('change',function(){ editor.save(); });
                },
                // 支持外部传入配置覆盖默认值
                ...(options.tinymce || {})
            };

            // 初始化tinymce
            // tinymce.init(tinymceOpts);

            // 初始化
            loadTinymce(TINY_JS_URL).then(function () {

                tinymce.init(tinymceOpts);
                
            }).catch(err => {
                console.error(err);
                layer.msg('编辑器加载失败');
            });

            // 实例对象，对外暴露API
            const inst = {
                elem: elem,
                // 获取编辑器实例
               // 修复：去掉#，提取id
                getEditor: function(){
                    let id = this.elem.replace(/^#/, '');
                    return tinymce.get(id);
                },
                // 获取编辑器内容
                getContent: function(){
                    const ed = this.getEditor();
                    return ed ? ed.getContent() : '';
                },
                // 获取编辑器纯文本内容
                getPlainText: function(){
                    const ed = this.getEditor();
                    return ed ? ed.getContent({format:'text'}) : '';
                },
                // 设置编辑器内容
                setContent: function(html){
                    const ed = this.getEditor();
                    ed && ed.setContent(html);
                },
                // 销毁编辑器
                destroy: function(){
                    const ed = this.getEditor();
                    if(ed) ed.remove();
                    delete instanceCache[elem];
                }
            };
            instanceCache[elem] = inst;
            return inst;
        }
    };

    // 加载tinymce插件
    function loadTinymce(url) {
        return new Promise((resolve, reject) => {
            if (window.tinymce) {
                return resolve();
            }
            const script = document.createElement('script');
            script.src = url;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error('tinymce 加载失败：' + url));
            document.head.appendChild(script);
        });
    }

    /**
     * 图片压缩
     * @param {Blob|File} file
     * @param {Object} config
     * @param {Function} callback
     */
    function imageCompress(file, config, callback){
        var ready = new FileReader();
        ready.readAsDataURL(file);
        ready.onload=function(){
            canvasDataURL(this.result, config, callback)
        }
    }
    function canvasDataURL(path, config, callback){
        var img = new Image();
        img.src = path;
        img.onload = function(){
            var that = this, quality = 0.7;
            var w = that.width, h = that.height, scale = w / h;
            w = config.width || w;
            h = config.height || (w / scale);
            //生成canvas
            var canvas = document.createElement('canvas');
            var ctx = canvas.getContext('2d');
            canvas.width = w;
            canvas.height = h;
            ctx.drawImage(that, 0, 0, w, h);
            if(config.quality && config.quality <= 1 && config.quality > 0){
                quality = config.quality;
            }
            callback(canvas.toDataURL('image/jpeg', quality));
        }
    }
    /**
     * base64转File
     * @param {string} urlData base64
     * @param {string|null} filename
     * @returns File|Blob
     */
    function convertBase64UrlTo(urlData, filename = null){
        var base64Arr = urlData.split(','), mime = base64Arr[0].match(/:(.*?);/)[1],
            bstr = atob(base64Arr[1]), n = bstr.length, u8arr = new Uint8Array(n);
        while(n--){
            u8arr[n] = bstr.charCodeAt(n);
        }
        return filename ? new File([u8arr], filename, {type:mime}) : new Blob([u8arr], {type:mime});
    }

    exports('editor', t);
});
