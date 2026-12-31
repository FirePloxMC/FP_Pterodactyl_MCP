<div class="row">
  <div class="col-md-6">
    <div class="box box-primary">
      <div class="box-header with-border">
        <h3 class="box-title">Connection</h3>
      </div>
      <div class="box-body">
        <div class="form-group no-margin">
          <label for="fpmcpUrl" class="control-label">URL</label>
          <div class="input-group">
            <input type="text" id="fpmcpUrl" class="form-control" value="{{ $connectionUrl }}" readonly>
            <span class="input-group-btn">
              <button type="button" id="fpmcpCopy" class="btn btn-default"><i class="fa fa-copy"></i> Copy</button>
            </span>
          </div>
          <p id="fpmcpCopyError" class="text-danger hidden">The URL could not be copied.</p>
        </div>
      </div>
    </div>
  </div>

  <div class="col-md-6">
    <form method="POST" action="{{ route('admin.extensions.fpmcp.post') }}">
      <div class="box box-primary">
        <div class="box-header with-border">
          <h3 class="box-title">Tools</h3>
        </div>
        <div class="box-body no-padding">
          <table class="table">
            @foreach ($tools as $tool => $enabled)
              <tr>
                <td><label for="fpmcp_{{ $tool }}" class="fpmcp-label"><code>{{ $tool }}</code></label></td>
                <td class="text-right">
                  <input type="checkbox" id="fpmcp_{{ $tool }}" class="fpmcp-switch" name="tools[{{ $tool }}]" value="1" @checked($enabled)>
                </td>
              </tr>
            @endforeach
          </table>
        </div>
        <div class="box-footer">
          {{ csrf_field() }}
          <button type="submit" class="btn btn-sm btn-primary pull-right">Save</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
  document.getElementById('fpmcpCopy').addEventListener('click', function () {
    var button = this;
    var input = document.getElementById('fpmcpUrl');
    var error = document.getElementById('fpmcpCopyError');

    input.select();
    var copied = document.execCommand('copy');
    error.classList.toggle('hidden', copied);

    if (copied) {
      button.innerHTML = '<i class="fa fa-check"></i> Copied';
      setTimeout(function () {
        button.innerHTML = '<i class="fa fa-copy"></i> Copy';
      }, 1500);
    }
  });
</script>
