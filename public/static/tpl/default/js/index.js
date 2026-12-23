layui.define(['layer'], function(exports) {
    var layer = layui.layer;

    // 登录状态
    fetch(LOGIN_STATUS)
    .then(res => res.json())
    .then(res => {
        let userHTML;
        if(res.code !== 0) {
            userHTML = `<a href="${LOGIN_PAGE}"><i class="layui-icon layui-icon-username" style="font-size: 20px;"></i></a>`;
        } else {
            // 删掉 onclick，加 class="logout-btn"
            userHTML = `
                <li class="layui-nav-item">
                    <a href="${USER_PAGE}"><i class="layui-icon layui-icon-friends" style="font-size: 20px;"></i></a>
                    <dl class="layui-nav-child">
                        <dd><a href="${USER_PAGE}">${USER_CENTER_LANG}</a></dd>
                        <dd><a href="javascript:void(0);" class="logout-btn">${LOGOUT_LANG}</a></dd> 
                    </dl>
                </li>`;
        }
        document.querySelector('.header-info').innerHTML = userHTML;
        layui.element.render('nav', 'header-filter-nav');

        // ✅ 在这里绑定登出点击事件
        const logoutBtn = document.querySelector('.logout-btn');
        if(logoutBtn){
            logoutBtn.addEventListener('click', function () {
                fetch(USER_LOGOUT)
                .then(res => res.json())
                .then(res => {
                    if(res.code === 0) {
                        layer.msg(res.msg);
                        window.location.href = res.url;
                    } else {
                        layer.msg(res.msg);
                    }
                })
                .catch(err => {
                    console.error('请求异常', err);
                });
            })
        }
    })
    .catch(err => {
        console.error('请求异常', err);
    });

    // 切换语言
    document.querySelectorAll('.select-lang').forEach(item => {
        item.addEventListener('click', function() {
            var lang = this.getAttribute('lang');
            fetch(LANGUAGE_SET, {
                method: 'POST',
                body: JSON.stringify({
                    language: lang
                }),
                headers: {
                    'Content-Type': 'application/json'
                }
            })
            .then(res => res.json())
            .then(res => {
                if(res.code === 0) {
                    window.location.reload();
                }
            })          
        })
    });

    exports('index', {});
});
